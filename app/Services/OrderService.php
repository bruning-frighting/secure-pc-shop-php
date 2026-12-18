<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Order;
use App\Models\OrderItem;
use App\Models\PaymentTransaction;
use App\Models\Product;
use Illuminate\Support\Facades\DB;

/**
 * Chuyển trạng thái đơn hàng: hủy (N1/F3) và nhận kết quả thanh toán (F2, idempotent).
 * Mọi thay đổi đều chạy trong transaction và khóa dòng đơn trước khi kiểm tra trạng thái.
 */
final class OrderService
{
    private const CANCELLABLE = ['pending', 'awaiting_payment'];

    /**
     * Hủy đơn và hoàn tồn kho. Không làm gì nếu đơn đã thanh toán hoặc không ở trạng thái hủy được.
     * Gọi lại sau khi hàm trả về để biết kết quả (status === 'cancelled').
     */
    public static function cancel(Order $order, string $actor): void
    {
        DB::transaction(function () use ($order, $actor): void {
            $locked = Order::query()->whereKey($order->id)->lockForUpdate()->first();
            if ($locked !== null) {
                self::cancelLocked($locked, $actor);
            }
        });

        $order->refresh();
    }

    /**
     * Hủy một đơn ĐÃ được khóa dòng trong transaction hiện tại và hoàn tồn kho đúng một lần.
     * Trả về true nếu đơn vừa được hủy.
     */
    private static function cancelLocked(Order $locked, string $actor): bool
    {
        if (! in_array($locked->status, self::CANCELLABLE, true) || $locked->payment_status === 'paid') {
            return false;
        }

        $items = OrderItem::query()->where('order_id', $locked->id)->orderBy('product_id')->get();
        foreach ($items as $item) {
            $product = Product::query()->whereKey($item->product_id)->lockForUpdate()->first();
            if ($product !== null) {
                $product->stock = $product->stock + (int) $item->quantity;
                $product->save();
            }
        }

        $locked->status = 'cancelled';
        $locked->save();
        SecurityLog::event('order_cancelled', $locked->order_code.' actor='.$actor, $locked->user_id);

        return true;
    }

    /**
     * A06: hủy đơn trả trước (chuyển khoản / cổng thanh toán) quá hạn mà chưa thanh toán và hoàn tồn kho,
     * để không ai giữ hàng vô thời hạn bằng đơn "ảo". Trả về số đơn đã hủy.
     */
    /**
     * Lần thanh toán tạo sau mốc này coi như còn đang diễn ra: link cổng thanh toán còn hạn
     * (payments.gateway_link_minutes) cộng thời gian chờ cổng gửi IPN (payments.ipn_grace_minutes).
     */
    private static function lastAttemptCutoff(): \Illuminate\Support\Carbon
    {
        return now()->subMinutes(max(1, (int) config('payments.gateway_link_minutes')) + max(0, (int) config('payments.ipn_grace_minutes')));
    }

    /** Đơn trả qua cổng đã quá hạn thanh toán: không mở thêm lần thanh toán mới (để lệnh hủy quá hạn chạy được). */
    public static function paymentWindowClosed(Order $order): bool
    {
        return $order->created_at !== null
            && $order->created_at->lt(now()->subMinutes(max(1, (int) config('payments.unpaid_ttl_minutes'))));
    }

    public static function expireUnpaid(): int
    {
        $gatewayCutoff = now()->subMinutes(max(1, (int) config('payments.unpaid_ttl_minutes')));
        $bankCutoff = now()->subHours(max(1, (int) config('payments.bank_unpaid_ttl_hours')));
        $attemptCutoff = self::lastAttemptCutoff();

        $candidates = Order::query()
            ->where('status', 'awaiting_payment')
            ->where('payment_status', '!=', 'paid')
            ->where(function ($q) use ($gatewayCutoff, $bankCutoff): void {
                $q->where(fn ($g) => $g->whereIn('payment_method', ['vnpay', 'momo'])->where('created_at', '<', $gatewayCutoff))
                    ->orWhere(fn ($b) => $b->where('payment_method', 'bank')->where('created_at', '<', $bankCutoff));
            })
            // Khách đang ở trang cổng thanh toán (link còn hạn + thời gian chờ IPN): chưa hủy, kẻo khách trả tiền
            // cho một đơn đã bị hủy.
            ->whereNotExists(fn ($t) => $t->selectRaw('1')->from('payment_transactions')
                ->whereColumn('payment_transactions.order_id', 'orders.id')
                ->where('payment_transactions.status', 'created')
                ->where('payment_transactions.created_at', '>=', $attemptCutoff))
            ->orderBy('id')
            ->limit(500)
            ->pluck('id');

        $expired = 0;
        foreach ($candidates as $id) {
            $done = DB::transaction(function () use ($id): bool {
                $locked = Order::query()->whereKey($id)->lockForUpdate()->first();
                // Kiểm lại sau khi khóa: IPN có thể vừa đánh dấu đã trả.
                if ($locked === null || $locked->status !== 'awaiting_payment' || $locked->payment_status === 'paid') {
                    return false;
                }
                $paying = PaymentTransaction::query()->where('order_id', $locked->id)->where('status', 'created')
                    ->where('created_at', '>=', self::lastAttemptCutoff())->exists();
                if ($paying) {
                    return false;
                }

                return self::cancelLocked($locked, 'system:expired');
            });
            $expired += $done ? 1 : 0;
        }

        return $expired;
    }

    /**
     * Áp kết quả cổng thanh toán. Trả về [rsp, msg] theo quy ước VNPay IPN:
     * 00 thành công, 01 không tìm thấy, 02 đã xử lý, 04 sai số tiền, 97 sai chữ ký, 99 lỗi khác.
     *
     * @return array{0:string,1:string}
     */
    public static function applyPaymentResult(
        string $provider,
        string $txnRef,
        int $amount,
        bool $success,
        string $gatewayTxnNo,
        string $code,
    ): array {
        return DB::transaction(function () use ($provider, $txnRef, $amount, $success, $gatewayTxnNo, $code): array {
            $txn = PaymentTransaction::query()
                ->where('provider', $provider)
                ->where('txn_ref', $txnRef)
                ->lockForUpdate()
                ->first();
            if ($txn === null) {
                return ['01', 'Order not found'];
            }

            $order = Order::query()->whereKey($txn->order_id)->lockForUpdate()->first();
            if ($order === null) {
                return ['01', 'Order not found'];
            }

            if ($amount !== (int) $txn->amount || $amount !== (int) $order->total) {
                SecurityLog::event('payment_amount_mismatch', $provider.' '.$txnRef, $order->user_id);

                return ['04', 'Invalid amount'];
            }

            if ($txn->status !== 'created') {
                return ['02', 'Order already confirmed'];
            }

            $txn->gateway_txn_no = $gatewayTxnNo;
            $txn->response_code = $code;

            // F2: thanh toán đến sau khi đơn đã hủy không được đánh dấu đã trả.
            if ($order->status === 'cancelled') {
                $txn->status = 'failed';
                $txn->save();
                // Cổng đã trừ tiền khách cho một đơn đã hủy: báo admin (email cảnh báo) để HOÀN TIỀN thủ công.
                SecurityLog::event('payment_after_cancel', sprintf('%s %s txn=%s %s', $provider, $order->order_code, $txnRef,
                    $success ? 'DA_TRU_TIEN amount='.$amount.' -> can hoan tien' : 'that_bai'), $order->user_id);

                return ['00', 'Confirm Success'];
            }

            if ($success) {
                $txn->status = 'success';
                $txn->save();
                if ($order->payment_status === 'paid') {
                    // Khách đã trả bằng giao dịch khác của cùng đơn: không đổi đơn, báo admin để hoàn tiền lần trả thừa.
                    SecurityLog::event('payment_duplicate', $provider.' '.$order->order_code.' txn='.$txnRef, $order->user_id);

                    return ['00', 'Confirm Success'];
                }
                $order->status = 'paid';
                $order->payment_status = 'paid';
                $order->paid_at = now();
                $order->save();
                SecurityLog::event('payment_success', $provider.' '.$order->order_code, $order->user_id);

                return ['00', 'Confirm Success'];
            }

            $txn->status = 'failed';
            $txn->save();
            SecurityLog::event('payment_failed', $provider.' '.$order->order_code.' code='.$code, $order->user_id);

            // Kết quả thất bại đến muộn của một giao dịch cũ không được ghi đè đơn đã thanh toán.
            if ($order->payment_status === 'paid') {
                return ['00', 'Confirm Success'];
            }

            $otherPending = PaymentTransaction::query()
                ->where('order_id', $order->id)
                ->whereKeyNot($txn->id)
                ->where('status', 'created')
                ->exists();

            if ($otherPending) {
                // Còn một lần thanh toán khác đang chờ kết quả: giữ hàng, chỉ đánh dấu lần này thất bại.
                $order->payment_status = 'failed';
                $order->save();
            } else {
                // Thanh toán thất bại và không còn giao dịch nào đang chờ: hủy đơn, hoàn tồn kho ngay.
                self::cancelLocked($order, 'system:payment_failed');
            }

            return ['00', 'Confirm Success'];
        });
    }
}
