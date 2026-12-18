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
            if ($locked === null) {
                return;
            }
            if (! in_array($locked->status, self::CANCELLABLE, true) || $locked->payment_status === 'paid') {
                return;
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
        });

        $order->refresh();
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
                SecurityLog::event('payment_after_cancel', $provider.' '.$order->order_code, $order->user_id);

                return ['00', 'Confirm Success'];
            }

            if ($success) {
                $txn->status = 'success';
                $txn->save();
                $order->status = 'paid';
                $order->payment_status = 'paid';
                $order->paid_at = now();
                $order->save();
                SecurityLog::event('payment_success', $provider.' '.$order->order_code, $order->user_id);
            } else {
                $txn->status = 'failed';
                $txn->save();
                $order->payment_status = 'failed';
                $order->save();
                SecurityLog::event('payment_failed', $provider.' '.$order->order_code.' code='.$code, $order->user_id);
            }

            return ['00', 'Confirm Success'];
        });
    }
}
