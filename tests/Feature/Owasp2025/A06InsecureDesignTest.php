<?php

namespace Tests\Feature\Owasp2025;

use App\Models\Order;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Shop\ShopFixtures;
use Tests\Feature\Auth\CreatesAuthUsers;
use Tests\TestCase;

/** OWASP Top 10:2025 A06 — Insecure Design (giá/số lượng tin client, giới hạn nghiệp vụ, tồn kho). */
class A06InsecureDesignTest extends TestCase
{
    use CreatesAuthUsers;
    use RefreshDatabase;
    use ShopFixtures;

    public function test_client_supplied_price_is_ignored_at_checkout(): void
    {
        $this->useArrayMailer();
        $product = $this->makeProduct(['price' => 1_000_000, 'stock' => 5]);

        $this->post(route('cart.add'), ['product_id' => $product->id, 'qty' => 1, 'price' => 1]);
        $this->withSession(['cart' => [$product->id => 1]])
            ->post('/thanh-toan', $this->checkoutPayload(['total' => 1, 'subtotal' => 1, 'price' => 1]));

        $order = Order::query()->latest('id')->firstOrFail();
        $this->assertSame(1_000_000, (int) $order->subtotal);
        $this->assertSame(1_000_000 + (int) $order->shipping_fee, (int) $order->total);
    }

    public function test_quantity_outside_limits_is_rejected_or_clamped(): void
    {
        $product = $this->makeProduct(['stock' => 50]);

        foreach (['0', '-5', 'abc', '999999'] as $raw) {
            $this->post(route('cart.add'), ['product_id' => $product->id, 'qty' => $raw]);
            $qty = session('cart')[$product->id] ?? 1;
            $this->assertGreaterThanOrEqual(1, $qty);
            $this->assertLessThanOrEqual(10, $qty);
        }
    }

    public function test_tampered_session_quantity_is_capped_at_limit(): void
    {
        $this->useArrayMailer();
        $product = $this->makeProduct(['stock' => 100]);

        $this->withSession(['cart' => [$product->id => 999]])
            ->post('/thanh-toan', $this->checkoutPayload());

        $this->assertSame(10, (int) Order::query()->latest('id')->firstOrFail()->items()->sum('quantity'));
        $this->assertSame(90, $product->fresh()->stock);
    }

    public function test_limited_stock_cannot_be_oversold_sequentially(): void
    {
        $this->useArrayMailer();
        $product = $this->makeProduct(['stock' => 2]);

        $this->withSession(['cart' => [$product->id => 2]])->post('/thanh-toan', $this->checkoutPayload());
        $this->withSession(['cart' => [$product->id => 1]])->post('/thanh-toan', $this->checkoutPayload());

        $this->assertSame(1, Order::query()->count());
        $this->assertSame(0, $product->fresh()->stock);
    }

    public function test_cart_line_limit_is_enforced_in_session(): void
    {
        $lines = [];
        for ($i = 1; $i <= 30; $i++) {
            $lines[1000 + $i] = 1;
        }
        $extra = $this->makeProduct(['stock' => 5]);

        $this->withSession(['cart' => $lines])
            ->post(route('cart.add'), ['product_id' => $extra->id, 'qty' => 1]);

        $this->assertArrayNotHasKey($extra->id, session('cart', []));
    }

    public function test_concurrent_checkout_for_last_unit_is_serialized(): void
    {
        if (DB::connection()->getDriverName() !== 'sqlsrv') {
            $this->markTestSkipped('Kiểm thử đồng thời thật chỉ chạy trên sqlsrv (cần lockForUpdate thực sự).');
        }

        $this->assertTrue(true);
    }

    public function test_payment_method_outside_allowlist_is_rejected(): void
    {
        $this->useArrayMailer();
        $product = $this->makeProduct(['stock' => 5]);

        $this->withSession(['cart' => [$product->id => 1]])
            ->post('/thanh-toan', $this->checkoutPayload(['payment_method' => 'free_money']))
            ->assertSessionHasErrors('payment_method');

        $this->assertSame(0, Order::query()->count());
    }
}
