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
