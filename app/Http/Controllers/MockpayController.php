<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Services\Payments;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Cổng thanh toán thử nghiệm nội bộ. Chỉ hoạt động khi chưa có khóa sandbox thật
 * và không bao giờ ở production (Payments::vnpayIsMock / momoIsMock, F1).
 */
class MockpayController extends Controller
{
    public function vnpay(Request $request): View
    {
        abort_unless(Payments::vnpayIsMock(), 404);

        $params = $this->scalars($request->query());

        return view('mockpay.gateway', [
            'provider' => 'VNPay',
            'method' => 'Thẻ ATM / Visa / Mastercard (VNPay)',
            'valid' => Payments::vnpayVerify($params),
            'amount' => intdiv((int) ($params['vnp_Amount'] ?? 0), 100),
            'info' => $params['vnp_OrderInfo'] ?? '',
            'ref' => $params['vnp_TxnRef'] ?? '',
            'params' => $params,
            'action' => route('mockpay.vnpay_result'),
        ]);
    }

    public function vnpayResult(Request $request): RedirectResponse
    {
        abort_unless(Payments::vnpayIsMock(), 404);

        $req = [];
        foreach ($request->post() as $k => $v) {
            if (is_string($k) && str_starts_with($k, 'vnp_') && is_scalar($v)) {
                $req[$k] = (string) $v;
            }
        }
        abort_unless(Payments::vnpayVerify($req), 400);

        $ok = $request->input('outcome') === 'success';
        $resp = [
            'vnp_TmnCode' => $req['vnp_TmnCode'] ?? '',
            'vnp_Amount' => $req['vnp_Amount'] ?? '',
            'vnp_BankCode' => 'NCB',
            'vnp_CardType' => 'ATM',
            'vnp_OrderInfo' => $req['vnp_OrderInfo'] ?? '',
            'vnp_PayDate' => now()->setTimezone(Payments::vnTz())->format('YmdHis'),
            'vnp_ResponseCode' => $ok ? '00' : '24',
            'vnp_TransactionNo' => (string) random_int(0, 99999999),
            'vnp_TransactionStatus' => $ok ? '00' : '02',
            'vnp_TxnRef' => $req['vnp_TxnRef'] ?? '',
        ];
        $resp['vnp_SecureHash'] = Payments::vnpaySign($resp);

        return redirect(route('checkout.vnpay_return', [], false).'?'.http_build_query($resp));
    }

    public function momo(Request $request): View
    {
        abort_unless(Payments::momoIsMock(), 404);

        $params = $this->scalars($request->query());
        $valid = hash_equals(
            (string) ($params['signature'] ?? ''),
            Payments::momoCreateSignature($params),
        );

        return view('mockpay.gateway', [
            'provider' => 'MoMo',
            'method' => 'Ví MoMo',
            'valid' => $valid,
            'amount' => (int) ($params['amount'] ?? 0),
            'info' => $params['orderInfo'] ?? '',
            'ref' => $params['orderId'] ?? '',
            'params' => $params,
            'action' => route('mockpay.momo_result'),
        ]);
    }

    public function momoResult(Request $request): RedirectResponse
    {
        abort_unless(Payments::momoIsMock(), 404);

        $req = $this->scalars($request->post());
        abort_unless(
            hash_equals((string) ($req['signature'] ?? ''), Payments::momoCreateSignature($req)),
            400,
        );

        [$partner] = Payments::momoKeys();
        $ok = $request->input('outcome') === 'success';
        $data = [
            'partnerCode' => $partner,
            'orderId' => substr((string) ($req['orderId'] ?? ''), 0, 64),
            'requestId' => substr((string) ($req['requestId'] ?? ''), 0, 64),
            'amount' => substr((string) ($req['amount'] ?? '0'), 0, 15),
            'orderInfo' => substr((string) ($req['orderInfo'] ?? ''), 0, 200),
            'orderType' => 'momo_wallet',
            'transId' => (string) random_int(0, 9999999999),
            'resultCode' => $ok ? '0' : '1006',
            'message' => $ok ? 'Successful.' : 'Transaction denied by user.',
            'payType' => 'qr',
            'responseTime' => (string) (int) (microtime(true) * 1000),
            'extraData' => '',
        ];
        $data['signature'] = Payments::momoResultSignature($data);

        return redirect(route('checkout.momo_return', [], false).'?'.http_build_query($data));
    }

    /** @param array<mixed> $input @return array<string,string> */
    private function scalars(array $input): array
    {
        $out = [];
        foreach ($input as $k => $v) {
            if (is_scalar($v)) {
                $out[(string) $k] = (string) $v;
            }
        }

        return $out;
    }
}
