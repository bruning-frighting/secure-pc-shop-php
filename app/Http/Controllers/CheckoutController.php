<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Exceptions\DecryptionFailed;
use App\Exceptions\DeliveryError;
use App\Exceptions\OtpError;
use App\Http\Requests\CheckoutRequest;
use App\Http\Requests\OrderLookupRequest;
use App\Models\Order;
use App\Models\PaymentTransaction;
use App\Services\CheckoutService;
use App\Services\FieldCrypto;
use App\Services\Notify;
use App\Services\OrderService;
use App\Services\Otp;
use App\Services\Payments;
use App\Services\SecurityLog;
use App\Support\Address;
use App\Support\Cart;
use App\Support\VietQr;
use DomainException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Http\Response;
use Illuminate\View\View;
use Throwable;

/**
 * Đặt hàng, thanh toán, tra cứu đơn cho khách vãng lai và xử lý kết quả cổng thanh toán.
 */
class CheckoutController extends Controller
{
    /** Phương thức chuyển khách sang cổng thanh toán (tạo giao dịch). Chuyển khoản do admin đối soát nên không nằm ở đây. */
    private const GATEWAY_METHODS = ['vnpay', 'momo'];

    /** N10: số lần tra cứu sai tối đa cho MỖI mã đơn trong một giờ (độc lập IP). */
    private const LOOKUP_MAX_FAILURES = 5;

    public function show(Request $request): View|RedirectResponse
    {
        if ($blocked = Cart::adminRedirect($request)) {
            return $blocked;
        }

        $lines = Cart::lines(Cart::items());
        if ($lines === []) {
            return redirect()->route('cart.view')->with('info', 'Giỏ hàng đang trống.');
        }

        $subtotal = Cart::subtotal($lines);
        $shipping = Cart::shippingFor($subtotal);
        $prefill = $this->prefill($request);
        $province = (string) old('province', $prefill['province'] ?? '');

        return view('checkout.checkout', [
            'lines' => $lines,
            'subtotal' => $subtotal,
            'shipping' => $shipping,
            'total' => $subtotal + $shipping,
            'prefill' => $prefill,
            'provinces' => Address::provinceChoices(),
            'wards' => Address::wardChoices($province !== '' ? $province : null),
            'selectedWard' => (string) old('ward', $prefill['ward'] ?? ''),
        ]);
    }

    public function place(CheckoutRequest $request): RedirectResponse
    {
        if ($blocked = Cart::adminRedirect($request)) {
            return $blocked;
        }

        $cart = Cart::items();
        if (Cart::lines($cart) === []) {
            return redirect()->route('cart.view')->with('info', 'Giỏ hàng đang trống.');
        }

        $data = $request->orderData();
        $user = $request->user();
        try {
            $order = CheckoutService::placeOrder($cart, $data, $user?->id);
        } catch (DomainException $e) {
            return redirect()->route('cart.view')->with('danger', $e->getMessage());
        }

        Cart::save([]);
        if ($user === null) {
            // Khách vãng lai: chỉ phiên hiện tại được xem đơn vừa đặt
            $guest = array_merge(session()->get('guest_orders', []), [$order->order_code]);
            session()->put('guest_orders', array_slice($guest, -5));
        }

        SecurityLog::event(
            'order_created',
            $order->order_code.' '.$order->payment_method.' '.$order->total.' guest='.($user === null ? 'true' : 'false'),
            $user?->id,
        );
        $this->sendConfirmation($order, $data['email']);

        if (in_array($order->payment_method, self::GATEWAY_METHODS, true)) {
            return redirect()->route('checkout.pay', ['code' => $order->order_code]);
        }

        return redirect()->route('checkout.done', ['code' => $order->order_code]);
    }

    public function done(Request $request, string $code): View
    {
        $order = $this->myOrder($request, $code);
        $bank = $order->payment_method === 'bank' && $order->payment_status !== 'paid'
            && $order->status !== 'cancelled' && CheckoutRequest::bankEnabled()
            ? $this->bankInfo($order)
            : null;

        return view('checkout.done', [
            'order' => $order,
            'bank' => $bank,
            'address' => $this->safeDecrypt($order->address_enc, $order->order_code),
            'phone' => SecurityLog::mask((string) $this->safeDecrypt($order->phone_enc, $order->order_code)),
        ]);
    }

    public function pay(Request $request, string $code): RedirectResponse
    {
        $order = $this->myOrder($request, $code);
        if (! in_array($order->payment_method, self::GATEWAY_METHODS, true)
            || $order->payment_status === 'paid'
            || $order->status === 'cancelled') {
            return redirect()->route('checkout.done', ['code' => $order->order_code]);
        }
        if (OrderService::paymentWindowClosed($order)) {
            return redirect()->route('checkout.done', ['code' => $order->order_code])
                ->with('warning', 'Đơn hàng đã quá hạn thanh toán và sẽ được hủy tự động. Vui lòng đặt lại đơn mới.');
        }

        $txnRef = Payments::newTxnRef($order->order_code);
        PaymentTransaction::query()->create([
            'order_id' => $order->id,
            'provider' => $order->payment_method,
            'txn_ref' => $txnRef,
            'amount' => $order->total,
            'status' => 'created',
            'created_at' => now(),
        ]);

        try {
            $url = $order->payment_method === 'vnpay'
                ? Payments::vnpayPaymentUrl($order, $txnRef, (string) $request->ip())
                : Payments::momoCreatePayment($order, $txnRef);
        } catch (Throwable $e) {
            Log::error('Lỗi tạo thanh toán', ['exception' => $e::class]);

            return redirect()->route('checkout.done', ['code' => $order->order_code])
                ->with('danger', 'Không kết nối được cổng thanh toán, vui lòng thử lại sau.');
        }

        return redirect()->away($url);
    }

    public function cancel(Request $request, string $code): RedirectResponse
    {
        $order = $this->myOrder($request, $code);
        OrderService::cancel($order, 'customer');
        $order->refresh();

        if ($order->status === 'cancelled') {
            $flash = ['info', 'Đã hủy đơn hàng.'];
        } else {
            $flash = ['warning', 'Đơn hàng này không thể hủy.'];
        }

        $target = $request->user() !== null
            ? route('account.order_detail', ['code' => $order->order_code], false)
            : route('checkout.done', ['code' => $order->order_code], false);

        return redirect($target)->with($flash[0], $flash[1]);
    }

    public function lookupForm(): View
    {
        return view('checkout.lookup');
    }

    public function lookup(OrderLookupRequest $request): RedirectResponse
    {
        $code = (string) $request->validated('order_code');
        $phone = Address::normalizePhone((string) $request->validated('phone'));

        $order = Order::query()->where('order_code', $code)->first();
        $limited = $this->lookupLimited($code);
        $ok = $order !== null && ! $limited && $this->phoneMatches($order, $phone, $code);

        if (! $ok) {
            $this->recordLookupFailure($code);
        }

        if ($ok && $order->user_id !== null) {
            return redirect()
                ->route('auth.login', ['next' => route('account.order_detail', ['code' => $order->order_code], false)])
                ->with('info', 'Đơn hàng này thuộc một tài khoản. Vui lòng đăng nhập để xem chi tiết.');
        }

        if ($ok) {
            $email = (string) $this->safeDecrypt($order->email_enc, $code);
            try {
                $otpId = Otp::issue('order_lookup', 'email', $email, null, $order->order_code);
            } catch (OtpError $e) {
                return redirect()->route('checkout.lookup')->withInput()->with('warning', $e->getMessage());
            }
            session()->put('lookup_otp', $otpId);
            session()->put('lookup_code', $order->order_code);
            session()->put('lookup_target', SecurityLog::mask($email));
        } else {
            SecurityLog::event('order_lookup_failed', $code);
            session()->forget('lookup_otp');
            session()->put('lookup_code', $code);
            session()->put('lookup_target', 'email đã dùng khi đặt hàng');
        }
        session()->put('lookup_at', time());

        return redirect()->route('checkout.lookup_verify');
    }

    public function lookupVerifyForm(): View|RedirectResponse
    {
        if (! $this->lookupPending()) {
            return redirect()->route('checkout.lookup');
        }

        return view('checkout.lookup_verify', ['target' => session('lookup_target')]);
    }

    public function lookupVerify(Request $request): RedirectResponse
    {
        if (! $this->lookupPending()) {
            return redirect()->route('checkout.lookup');
        }

        $request->validate(
            ['code' => ['required', 'string', 'regex:/^\d{6}$/']],
            [
                'code.required' => 'Vui lòng nhập thông tin này.',
                'code.regex' => 'Mã xác thực gồm 6 chữ số.',
            ],
        );

        $code = (string) session('lookup_code');
        $otpId = session('lookup_otp');
        try {
            $valid = is_int($otpId)
                && Otp::verify($otpId, (string) $request->input('code'), 'order_lookup', null, $code);
        } catch (OtpError $e) {
            return back()->with('danger', $e->getMessage());
        }

        if (! $valid) {
            return back()->with('danger', 'Mã xác thực không đúng.');
        }

        session()->forget(['lookup_code', 'lookup_otp', 'lookup_target', 'lookup_at']);
        $guest = array_merge(session()->get('guest_orders', []), [$code]);
        session()->put('guest_orders', array_slice($guest, -5));

        return redirect()->route('checkout.done', ['code' => $code]);
    }

    /** VNPay: trình duyệt khách quay về sau thanh toán (kết quả đã ký). */
    public function vnpayReturn(Request $request): RedirectResponse
    {
        [$rsp, $txn] = $this->vnpayProcess($this->scalarParams($request->query()));

        return $this->afterGateway($rsp, $txn);
    }

    /** VNPay IPN: máy chủ VNPay gọi lại, trả JSON {RspCode, Message}. */
    public function vnpayIpn(Request $request): JsonResponse
    {
        [$rsp, , $msg] = $this->vnpayProcess($this->scalarParams($request->query()));

        return response()->json(['RspCode' => $rsp, 'Message' => $msg]);
    }

    public function momoReturn(Request $request): RedirectResponse
    {
        [$rsp, $txn] = $this->momoProcess($this->scalarParams($request->query()));

        return $this->afterGateway($rsp, $txn);
    }

    /** MoMo IPN: 204 khi xử lý được (00/02), ngược lại 400. */
    public function momoIpn(Request $request): Response|JsonResponse
    {
        $body = $request->json()->all();
        $data = [];
        foreach ($body as $k => $v) {
            $data[(string) $k] = is_array($v) ? (string) json_encode($v) : (string) ($v ?? '');
        }
        [$rsp] = $this->momoProcess($data);

        if (in_array($rsp, ['00', '02'], true)) {
            return response()->noContent();
        }

        return response()->json(['error' => $rsp], 400);
    }

    // ===================================================================
    // Helpers
    // ===================================================================

    /** Chủ đơn: khách đăng nhập đúng user_id, hoặc khách vãng lai trong phiên đã đặt/tra cứu đơn đó. */
    private function myOrder(Request $request, string $code): Order
    {
        $code = substr($code, 0, 20);
        $user = $request->user();
        $order = null;
        if ($user !== null) {
            $order = Order::query()->where('order_code', $code)->where('user_id', $user->id)->first();
        } elseif (in_array($code, session()->get('guest_orders', []), true)) {
            $order = Order::query()->where('order_code', $code)->whereNull('user_id')->first();
        }
        abort_if($order === null, 404);

        return $order;
    }

    /** @return array{province:?string,ward:?string,street:?string,full_name:?string,phone:?string,email:?string} */
    private function prefill(Request $request): array
    {
        $user = $request->user();
        if ($user === null || $request->isMethod('post')) {
            return [];
        }

        $addr = [];
        $raw = $this->safeDecrypt($user->address_enc, 'user');
        if ($raw !== null && $raw !== '') {
            $decoded = json_decode($raw, true);
            $addr = is_array($decoded) ? $decoded : [];
        }

        return [
            'recipient_name' => (string) $user->full_name,
            'phone' => (string) $this->safeDecrypt($user->phone_enc, 'user'),
            'email' => (string) $user->email,
            'province' => isset($addr['province']) ? (string) $addr['province'] : null,
            'ward' => isset($addr['ward']) ? (string) $addr['ward'] : null,
            'street' => isset($addr['street']) ? (string) $addr['street'] : null,
        ];
    }

    private function sendConfirmation(Order $order, string $email): void
    {
        $shopName = (string) config('shop.name');
        $lines = $order->items->map(fn ($it) => '- '.$it->product_name.' x '.$it->quantity)->implode("\n");
        $total = number_format($order->total, 0, ',', '.');
        $method = Order::PAYMENT_METHODS[$order->payment_method] ?? $order->payment_method;
        $text = "Cảm ơn bạn đã đặt hàng tại {$shopName}!\n\nMã đơn hàng: {$order->order_code}\n{$lines}\n"
            ."Tổng thanh toán: {$total}đ\nPhương thức: {$method}\n\n"
            .'Bạn có thể tra cứu đơn hàng bằng mã đơn và số điện thoại đặt hàng tại mục Tra cứu đơn hàng.';

        try {
            Notify::sendEmail($email, 'Xác nhận đơn hàng '.$order->order_code, $text);
        } catch (DeliveryError) {
            Log::channel('security')->warning('Không gửi được email xác nhận đơn '.$order->order_code);
        }
    }

    /** @return array{qr:string,bank:string,account:string,holder:string,content:string} */
    private function bankInfo(Order $order): array
    {
        $payload = VietQr::payload(
            (string) config('payments.bank.bin'),
            (string) config('payments.bank.account_no'),
            (int) $order->total,
            $order->order_code,
        );

        return [
            'qr' => VietQr::pngDataUri($payload),
            'bank' => (string) config('payments.bank.name'),
            'account' => (string) config('payments.bank.account_no'),
            'holder' => (string) config('payments.bank.account_name'),
            'content' => $order->order_code,
        ];
    }

    /** Giải mã trường đã mã hóa; dữ liệu bị sửa thì ghi log và trả về null (N4, fail-closed). */
    private function safeDecrypt(?string $stored, string $ref): ?string
    {
        try {
            return FieldCrypto::decrypt($stored);
        } catch (DecryptionFailed) {
            SecurityLog::event('field_tamper', substr($ref, 0, 40));

            return null;
        }
    }

    private function phoneMatches(Order $order, string $phone, string $code): bool
    {
        $stored = $this->safeDecrypt($order->phone_enc, $code);

        return $stored !== null && hash_equals($stored, $phone);
    }

    /** N10: đếm sai theo mã đơn (cache), không phụ thuộc IP. */
    private function lookupKey(string $code): string
    {
        return 'order-lookup-fail:'.hash('sha256', $code);
    }

    private function lookupLimited(string $code): bool
    {
        return (int) Cache::get($this->lookupKey($code), 0) >= self::LOOKUP_MAX_FAILURES;
    }

    private function recordLookupFailure(string $code): void
    {
        $key = $this->lookupKey($code);
        Cache::add($key, 0, now()->addHour());
        Cache::increment($key);
    }

    private function lookupPending(): bool
    {
        $code = session('lookup_code');
        $at = (int) session('lookup_at', 0);

        return is_string($code) && $code !== '' && time() - $at <= 600;
    }

    /** @param array<string,mixed> $input @return array<string,string> */
    private function scalarParams(array $input): array
    {
        $out = [];
        foreach ($input as $k => $v) {
            if (is_scalar($v)) {
                $out[(string) $k] = (string) $v;
            }
        }

        return $out;
    }

    /**
     * Xử lý callback VNPay (đã kiểm chữ ký + số tiền). Trả về [rsp, txn, msg].
     *
     * @param  array<string,string>  $params
     * @return array{0:string,1:?PaymentTransaction,2:string}
     */
    private function vnpayProcess(array $params): array
    {
        $ref = substr((string) ($params['vnp_TxnRef'] ?? ''), 0, 64);
        if (! Payments::vnpayVerify($params)) {
            SecurityLog::event('payment_bad_signature', 'vnpay '.$ref);

            return ['97', null, 'Invalid signature'];
        }

        $rawAmount = (string) ($params['vnp_Amount'] ?? '0');
        if (preg_match('/^\d{1,15}$/', $rawAmount) !== 1) {
            return ['99', null, 'Invalid request'];
        }
        $amount = intdiv((int) $rawAmount, 100);
        $ok = ($params['vnp_ResponseCode'] ?? '') === '00'
            && ($params['vnp_TransactionStatus'] ?? '00') === '00';

        [$rsp, $msg] = OrderService::applyPaymentResult(
            'vnpay',
            $ref,
            $amount,
            $ok,
            substr((string) ($params['vnp_TransactionNo'] ?? ''), 0, 64),
            substr((string) ($params['vnp_ResponseCode'] ?? ''), 0, 10),
        );
        $txn = PaymentTransaction::query()->where('provider', 'vnpay')->where('txn_ref', $ref)->first();

        return [$rsp, $txn, $msg];
    }

    /**
     * @param  array<string,string>  $data
     * @return array{0:string,1:?PaymentTransaction}
     */
    private function momoProcess(array $data): array
    {
        $orderId = substr((string) ($data['orderId'] ?? ''), 0, 64);
        if (! Payments::momoVerify($data)) {
            SecurityLog::event('payment_bad_signature', 'momo '.$orderId);

            return ['97', null];
        }

        $rawAmount = (string) ($data['amount'] ?? '0');
        if (preg_match('/^\d{1,15}$/', $rawAmount) !== 1) {
            return ['99', null];
        }
        $ok = (string) ($data['resultCode'] ?? '') === '0';

        [$rsp] = OrderService::applyPaymentResult(
            'momo',
            $orderId,
            (int) $rawAmount,
            $ok,
            substr((string) ($data['transId'] ?? ''), 0, 64),
            substr((string) ($data['resultCode'] ?? ''), 0, 10),
        );
        $txn = PaymentTransaction::query()->where('provider', 'momo')->where('txn_ref', $orderId)->first();

        return [$rsp, $txn];
    }

    private function afterGateway(string $rsp, ?PaymentTransaction $txn): RedirectResponse
    {
        if (in_array($rsp, ['97', '99', '01'], true) || $txn === null) {
            return redirect()->route('shop.home')->with(
                'danger',
                'Không xác nhận được kết quả thanh toán. Nếu tài khoản của bạn đã bị trừ tiền, vui lòng liên hệ cửa hàng để được hỗ trợ.',
            );
        }

        $response = redirect()->route('checkout.done', ['code' => $txn->order->order_code]);
        if ($rsp === '04') {
            $response->with('danger', 'Số tiền thanh toán không khớp với đơn hàng. Giao dịch đã được chuyển cho bộ phận kiểm tra.');
        }
        if ($txn->status === 'success') {
            $response->with('success', 'Thanh toán thành công!');
        } elseif ($txn->status === 'failed') {
            $response->with('warning', 'Thanh toán chưa thành công. Bạn có thể thử thanh toán lại.');
        }

        return $response;
    }
}
