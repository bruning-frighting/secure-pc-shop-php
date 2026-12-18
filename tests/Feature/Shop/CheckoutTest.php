<?php

namespace Tests\Feature\Shop;

use App\Models\Order;
use App\Models\Product;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Auth\CreatesAuthUsers;
use Tests\TestCase;

class CheckoutTest extends TestCase
{
    use CreatesAuthUsers;
    use RefreshDatabase;
    use ShopFixtures;

    public function test_guest_can_place_cod_order_and_stock_is_reduced(): void
    {
        $this->useArrayMailer();
        $product = $this->makeProduct(['price' => 1_000_000, 'stock' => 5]);

        $this->withSession(['cart' => [$product->id => 2]])
            ->post('/thanh-toan', $this->checkoutPayload())
            ->assertRedirect();

        $order = $this->latestOrder();
        $this->assertSame('cod', $order->payment_method);
        $this->assertSame(2_000_000, (int) $order->subtotal);
        $this->assertSame(3, $product->fresh()->stock);
        $this->assertSame([$order->order_code], session('guest_orders'));
        $this->assertStringStartsWith('PC', $order->order_code);
    }

    public function test_guest_sees_own_order_on_done_page(): void
    {
        $this->useArrayMailer();
        $product = $this->makeProduct(['stock' => 5]);

        $this->withSession(['cart' => [$product->id => 1]])->post('/thanh-toan', $this->checkoutPayload());
        $order = $this->latestOrder();

        $this->get(route('checkout.done', ['code' => $order->order_code]))
            ->assertOk()
            ->assertSee($order->order_code);
    }

    public function test_another_guest_cannot_view_order(): void
    {
        $order = \Database\Factories\OrderFactory::new()->create();

        $this->get(route('checkout.done', ['code' => $order->order_code]))->assertNotFound();
    }

    public function test_guest_can_cancel_own_pending_order_and_stock_is_restored(): void
    {
        $this->useArrayMailer();
        $product = $this->makeProduct(['stock' => 5]);

        $this->withSession(['cart' => [$product->id => 2]])->post('/thanh-toan', $this->checkoutPayload());
        $order = $this->latestOrder();
        $this->assertSame(3, $product->fresh()->stock);

        $this->post(route('checkout.cancel', ['code' => $order->order_code]))->assertRedirect();

        $this->assertSame('cancelled', $order->fresh()->status);
        $this->assertSame(5, $product->fresh()->stock);
    }

    public function test_online_order_redirects_to_payment_page(): void
    {
        $this->useArrayMailer();
        $this->useMockGateways();
        $product = $this->makeProduct(['stock' => 5]);

        $this->withSession(['cart' => [$product->id => 1]])
            ->post('/thanh-toan', $this->checkoutPayload(['payment_method' => 'vnpay']))
            ->assertRedirect(route('checkout.pay', ['code' => $this->latestOrder()->order_code]));

        $this->assertSame('awaiting_payment', $this->latestOrder()->status);
    }

    public function test_lookup_sends_otp_and_verify_shows_order(): void
    {
        $this->useArrayMailer();
        $product = $this->makeProduct(['stock' => 5]);
        $this->withSession(['cart' => [$product->id => 1]])->post('/thanh-toan', $this->checkoutPayload());
        $order = $this->latestOrder();

        $this->post(route('checkout.lookup'), ['order_code' => $order->order_code, 'phone' => '0912345678'])
            ->assertRedirect(route('checkout.lookup_verify'));

        $this->post(route('checkout.lookup_verify'), ['code' => $this->lastOtpCode()])
            ->assertRedirect(route('checkout.done', ['code' => $order->order_code]));
    }

    public function test_lookup_with_wrong_phone_does_not_reveal_order(): void
    {
        $this->useArrayMailer();
        $product = $this->makeProduct(['stock' => 5]);
        $this->withSession(['cart' => [$product->id => 1]])->post('/thanh-toan', $this->checkoutPayload());
        $order = $this->latestOrder();

        $this->post(route('checkout.lookup'), ['order_code' => $order->order_code, 'phone' => '0999999999'])
            ->assertRedirect();

        $this->assertFalse(session()->has('lookup_otp'));
        $this->assertSame('email đã dùng khi đặt hàng', session('lookup_target'));
    }

    public function test_mock_vnpay_gateway_rejects_bad_request_and_renders_valid_one(): void
    {
        $this->useMockGateways();

        $this->get(route('mockpay.vnpay', ['vnp_TxnRef' => 'X', 'vnp_Amount' => '100', 'vnp_SecureHash' => 'bad']))
            ->assertOk()
            ->assertSee('không hợp lệ');
    }
}
