<?php

namespace Tests\Feature\Owasp2025;

use App\Models\Order;
use App\Models\PaymentTransaction;
use App\Services\Payments;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Shop\ShopFixtures;
use Tests\TestCase;

/** OWASP Top 10:2025 A08 — Software & Data Integrity Failures (chữ ký IPN, số tiền, replay, thanh toán sau hủy). */
class A08IntegrityFailuresTest extends TestCase
{
    use RefreshDatabase;
    use ShopFixtures;

    private function vnpayOrder(string $status = 'awaiting_payment', int $total = 1_000_000): array
    {
        $order = \Database\Factories\OrderFactory::new()->create([
            'status' => $status,
            'payment_method' => 'vnpay',
            'payment_status' => 'unpaid',
            'subtotal' => $total,
            'total' => $total,
        ]);
        $txn = PaymentTransaction::query()->create([
            'order_id' => $order->id,
            'provider' => 'vnpay',
            'txn_ref' => $order->order_code.'R1',
            'amount' => $total,
            'status' => 'created',
        ]);

        return [$order, $txn];
    }

    /** @return array<string,string> */
    private function signedVnpayParams(PaymentTransaction $txn, int $amountVnd, string $code = '00'): array
    {
        $params = [
            'vnp_Amount' => (string) ($amountVnd * 100),
            'vnp_TxnRef' => $txn->txn_ref,
            'vnp_ResponseCode' => $code,
            'vnp_TransactionStatus' => '00',
            'vnp_TransactionNo' => '9000001',
            'vnp_TmnCode' => 'TEST',
        ];
        $params['vnp_SecureHash'] = Payments::vnpaySign($params);

        return $params;
    }

    private function callVnpayIpn(array $params): array
    {
        return $this->getJson('/thanh-toan/vnpay/ipn?'.http_build_query($params))->assertOk()->json();
    }

    public function test_vnpay_ipn_with_bad_signature_is_rejected_and_order_untouched(): void
    {
        $this->useMockGateways();
        [$order, $txn] = $this->vnpayOrder();
        $params = $this->signedVnpayParams($txn, 1_000_000);
        $params['vnp_SecureHash'] = str_repeat('0', 128);

        $this->assertSame('97', $this->callVnpayIpn($params)['RspCode']);
        $this->assertSame('awaiting_payment', $order->fresh()->status);
        $this->assertSame('unpaid', $order->fresh()->payment_status);
    }

    public function test_vnpay_ipn_with_tampered_amount_is_rejected(): void
    {
        $this->useMockGateways();
        [$order, $txn] = $this->vnpayOrder(total: 1_000_000);
        $params = $this->signedVnpayParams($txn, 1);

        $this->assertSame('04', $this->callVnpayIpn($params)['RspCode']);
        $this->assertSame('unpaid', $order->fresh()->payment_status);
    }

    public function test_vnpay_ipn_with_valid_signature_marks_paid_once_and_replay_is_rejected(): void
    {
        $this->useMockGateways();
        [$order, $txn] = $this->vnpayOrder();
        $params = $this->signedVnpayParams($txn, 1_000_000);

        $this->assertSame('00', $this->callVnpayIpn($params)['RspCode']);
        $this->assertSame('paid', $order->fresh()->payment_status);

        $this->assertSame('02', $this->callVnpayIpn($params)['RspCode']);
        $this->assertSame('paid', $order->fresh()->payment_status);
    }

    /** Đơn VNPay có 1 dòng hàng, tồn kho đã bị trừ khi đặt (10 -> 8). @return array{0:Order,1:PaymentTransaction,2:\App\Models\Product} */
    private function vnpayOrderWithStock(): array
    {
        [$order, $txn] = $this->vnpayOrder();
        $product = $this->makeProduct(['stock' => 8]);
        $item = new \App\Models\OrderItem();
        $item->forceFill([
            'order_id' => $order->id,
            'product_id' => $product->id,
            'product_name' => $product->name,
            'unit_price' => 500_000,
            'quantity' => 2,
        ])->save();

        return [$order, $txn, $product];
    }

    public function test_failed_payment_cancels_order_and_restores_stock_once(): void
    {
        $this->useMockGateways();
        [$order, $txn, $product] = $this->vnpayOrderWithStock();
        $params = $this->signedVnpayParams($txn, 1_000_000, '24');

        $this->assertSame('00', $this->callVnpayIpn($params)['RspCode']);
        $this->assertSame('cancelled', $order->fresh()->status);
        $this->assertSame(10, $product->fresh()->stock);
        $this->assertSame('failed', $txn->fresh()->status);

        // Gửi lại cùng kết quả: đã xử lý, không hoàn kho lần nữa.
        $this->assertSame('02', $this->callVnpayIpn($params)['RspCode']);
        $this->assertSame(10, $product->fresh()->stock);
    }

    public function test_failed_payment_keeps_stock_while_another_attempt_is_pending(): void
    {
        $this->useMockGateways();
        [$order, $txn, $product] = $this->vnpayOrderWithStock();
        PaymentTransaction::query()->create([
            'order_id' => $order->id, 'provider' => 'vnpay', 'txn_ref' => $order->order_code.'R2',
            'amount' => 1_000_000, 'status' => 'created',
        ]);

        $this->callVnpayIpn($this->signedVnpayParams($txn, 1_000_000, '24'));

        $fresh = $order->fresh();
        $this->assertSame('awaiting_payment', $fresh->status);
        $this->assertSame('failed', $fresh->payment_status);
        $this->assertSame(8, $product->fresh()->stock);
    }

    public function test_late_failed_callback_of_old_attempt_does_not_override_paid_order(): void
    {
        $this->useMockGateways();
        [$order, $txnA] = $this->vnpayOrder();
        $txnB = PaymentTransaction::query()->create([
            'order_id' => $order->id, 'provider' => 'vnpay', 'txn_ref' => $order->order_code.'R2',
            'amount' => 1_000_000, 'status' => 'created',
        ]);

        $this->assertSame('00', $this->callVnpayIpn($this->signedVnpayParams($txnB, 1_000_000))['RspCode']);
        $this->assertSame('00', $this->callVnpayIpn($this->signedVnpayParams($txnA, 1_000_000, '24'))['RspCode']);

        $fresh = $order->fresh();
        $this->assertSame('paid', $fresh->status);
        $this->assertSame('paid', $fresh->payment_status);
    }

    public function test_second_successful_attempt_on_paid_order_is_flagged_not_reapplied(): void
    {
        $this->useMockGateways();
        [$order, $txnA] = $this->vnpayOrder();
        $txnB = PaymentTransaction::query()->create([
            'order_id' => $order->id, 'provider' => 'vnpay', 'txn_ref' => $order->order_code.'R2',
            'amount' => 1_000_000, 'status' => 'created',
        ]);

        $this->callVnpayIpn($this->signedVnpayParams($txnA, 1_000_000));
        $paidAt = $order->fresh()->paid_at;
        $this->callVnpayIpn($this->signedVnpayParams($txnB, 1_000_000));

        $this->assertEquals($paidAt, $order->fresh()->paid_at);
        $this->assertDatabaseHas('security_events', ['event' => 'payment_duplicate']);
    }

    public function test_payment_after_cancel_does_not_mark_order_paid(): void
    {
        $this->useMockGateways();
        [$order, $txn] = $this->vnpayOrder(status: 'cancelled');

        $this->callVnpayIpn($this->signedVnpayParams($txn, 1_000_000));

        $fresh = $order->fresh();
        $this->assertSame('cancelled', $fresh->status);
        $this->assertNotSame('paid', $fresh->payment_status);
    }

    public function test_momo_ipn_with_bad_signature_returns_400(): void
    {
        $this->useMockGateways();
        [$order] = $this->vnpayOrder();
        $order->update(['payment_method' => 'momo']);
        PaymentTransaction::query()->create([
            'order_id' => $order->id,
            'provider' => 'momo',
            'txn_ref' => $order->order_code,
            'amount' => 1_000_000,
            'status' => 'created',
        ]);

        $this->postJson('/thanh-toan/momo/ipn', [
            'orderId' => $order->order_code,
            'amount' => 1_000_000,
            'resultCode' => 0,
            'signature' => str_repeat('0', 64),
        ])->assertStatus(400);

        $this->assertSame('unpaid', $order->fresh()->payment_status);
    }

    public function test_momo_ipn_with_valid_signature_marks_paid(): void
    {
        $this->useMockGateways();
        [$order] = $this->vnpayOrder();
        $order->update(['payment_method' => 'momo']);
        PaymentTransaction::query()->create([
            'order_id' => $order->id,
            'provider' => 'momo',
            'txn_ref' => $order->order_code,
            'amount' => 1_000_000,
            'status' => 'created',
        ]);

        $data = [
            'orderId' => $order->order_code,
            'amount' => 1_000_000,
            'resultCode' => 0,
            'transId' => 'M123',
            'message' => 'Successful.',
        ];
        $data['signature'] = Payments::momoResultSignature($data);

        $this->postJson('/thanh-toan/momo/ipn', $data)->assertNoContent();
        $this->assertSame('paid', $order->fresh()->payment_status);
    }
}
