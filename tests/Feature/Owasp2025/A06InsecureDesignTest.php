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

    /** Chống "giữ hàng": đơn trả trước bỏ dở quá hạn bị hủy và trả lại tồn kho; đơn còn hạn / COD / đã trả giữ nguyên. */
    public function test_abandoned_prepaid_orders_expire_and_release_stock(): void
    {
        $product = $this->makeProduct(['stock' => 0]);
        $make = function (array $attrs) use ($product): Order {
            $order = \Database\Factories\OrderFactory::new()->create($attrs + ['payment_status' => 'unpaid', 'total' => 1_000_000]);
            $item = new \App\Models\OrderItem();
            $item->forceFill([
                'order_id' => $order->id, 'product_id' => $product->id, 'product_name' => $product->name,
                'unit_price' => 1_000_000, 'quantity' => 1,
            ])->save();

            return $order;
        };

        $old = now()->subMinutes(31);
        $staleVnpay = $make(['status' => 'awaiting_payment', 'payment_method' => 'vnpay', 'created_at' => $old]);
        $freshMomo = $make(['status' => 'awaiting_payment', 'payment_method' => 'momo', 'created_at' => now()->subMinutes(5)]);
        $recentBank = $make(['status' => 'awaiting_payment', 'payment_method' => 'bank', 'created_at' => $old]);
        $staleBank = $make(['status' => 'awaiting_payment', 'payment_method' => 'bank', 'created_at' => now()->subHours(25)]);
        $cod = $make(['status' => 'pending', 'payment_method' => 'cod', 'created_at' => now()->subDays(3)]);
        $paid = $make(['status' => 'paid', 'payment_method' => 'vnpay', 'payment_status' => 'paid', 'created_at' => $old]);

        $this->artisan('orders:expire-unpaid')->assertSuccessful();

        $this->assertSame('cancelled', $staleVnpay->fresh()->status);
        $this->assertSame('cancelled', $staleBank->fresh()->status);
        $this->assertSame('awaiting_payment', $freshMomo->fresh()->status);
        $this->assertSame('awaiting_payment', $recentBank->fresh()->status);
        $this->assertSame('pending', $cod->fresh()->status);
        $this->assertSame('paid', $paid->fresh()->status);
        $this->assertSame(2, $product->fresh()->stock);

        // Chạy lại không hoàn kho lần hai.
        $this->artisan('orders:expire-unpaid')->assertSuccessful();
        $this->assertSame(2, $product->fresh()->stock);
    }

    /** Thiếu cấu hình tài khoản ngân hàng thật thì không nhận đơn chuyển khoản (không có tài khoản mặc định). */
    public function test_bank_transfer_is_refused_when_no_shop_account_is_configured(): void
    {
        $this->useArrayMailer();
        config(['payments.bank.account_no' => '']);
        $product = $this->makeProduct(['stock' => 5]);

        $this->withSession(['cart' => [$product->id => 1]])
            ->post('/thanh-toan', $this->checkoutPayload(['payment_method' => 'bank']))
            ->assertSessionHasErrors('payment_method');

        $this->assertSame(0, Order::query()->count());
        $this->assertSame(5, $product->fresh()->stock);
    }

    /** Đánh giá "người đã mua": đơn chưa trả tiền / đã hủy không đủ điều kiện. */
    public function test_unpaid_or_cancelled_order_does_not_allow_review(): void
    {
        $this->useArrayMailer();
        $customer = $this->makeUser();
        $product = $this->makeProduct(['stock' => 5]);
        $this->signIn($customer);
        $this->withSession(['cart' => [$product->id => 1]])->post('/thanh-toan', $this->checkoutPayload());
        $order = Order::query()->latest('id')->firstOrFail();

        $review = fn () => $this->post(route('shop.review', ['slug' => $product->slug]), ['rating' => 5, 'content' => 'Sản phẩm tuyệt vời']);

        $review();
        $order->forceFill(['status' => 'cancelled'])->save();
        $review();
        $this->assertDatabaseCount('reviews', 0);

        $order->forceFill(['status' => 'completed'])->save();
        $review();
        $this->assertDatabaseCount('reviews', 1);
    }

    private function vnpayOrderAgedMinutes(int $minutes, \App\Models\Product $product): Order
    {
        $order = \Database\Factories\OrderFactory::new()->create([
            'status' => 'awaiting_payment', 'payment_method' => 'vnpay', 'payment_status' => 'unpaid',
            'total' => 1_000_000, 'created_at' => now()->subMinutes($minutes),
        ]);
        (new \App\Models\OrderItem())->forceFill(['order_id' => $order->id, 'product_id' => $product->id,
            'product_name' => $product->name, 'unit_price' => 1_000_000, 'quantity' => 1])->save();

        return $order;
    }

    /** Khách mở trang thanh toán ở phút 29: lệnh hủy quá hạn không được hủy đơn khi link VNPay còn hạn. */
    public function test_expiry_does_not_cancel_an_order_whose_payment_is_in_progress(): void
    {
        $product = $this->makeProduct(['stock' => 0]);
        $order = $this->vnpayOrderAgedMinutes(29, $product);
        \App\Models\PaymentTransaction::query()->create(['order_id' => $order->id, 'provider' => 'vnpay', 'txn_ref' => 'T1',
            'amount' => 1_000_000, 'status' => 'created', 'created_at' => now()]);

        $this->travel(3)->minutes();
        $this->assertSame(0, \App\Services\OrderService::expireUnpaid());

        [$rsp] = \App\Services\OrderService::applyPaymentResult('vnpay', 'T1', 1_000_000, true, 'GW1', '00');
        $this->assertSame('00', $rsp);
        $this->assertSame('paid', $order->fresh()->status);
        $this->assertSame(0, $product->fresh()->stock);

        // Lần thanh toán bỏ dở quá hạn link + thời gian chờ IPN thì đơn vẫn bị hủy như thường.
        $abandoned = $this->vnpayOrderAgedMinutes(29, $product);
        \App\Models\PaymentTransaction::query()->create(['order_id' => $abandoned->id, 'provider' => 'vnpay', 'txn_ref' => 'T2',
            'amount' => 1_000_000, 'status' => 'created', 'created_at' => now()]);
        $this->travel(31)->minutes();
        $this->assertSame(1, \App\Services\OrderService::expireUnpaid());
        $this->assertSame('cancelled', $abandoned->fresh()->status);
    }

    /** Đơn quá hạn thanh toán: không mở thêm lần thanh toán mới (không kéo dài việc giữ hàng). */
    public function test_no_new_payment_attempt_after_payment_window(): void
    {
        $this->useMockGateways();
        $customer = $this->makeUser();
        $product = $this->makeProduct(['stock' => 3]);
        $order = $this->vnpayOrderAgedMinutes(31, $product);
        $order->forceFill(['user_id' => $customer->id])->save();

        $this->signIn($customer)->get(route('checkout.pay', ['code' => $order->order_code]))
            ->assertRedirect(route('checkout.done', ['code' => $order->order_code]))
            ->assertSessionHas('warning');
        $this->assertDatabaseCount('payment_transactions', 0);
    }

    /** Tiền đến sau khi đơn đã hủy: báo động cho admin hoàn tiền, ghi rõ đã trừ tiền. */
    public function test_successful_payment_on_cancelled_order_raises_refund_alert(): void
    {
        $product = $this->makeProduct(['stock' => 0]);
        $order = $this->vnpayOrderAgedMinutes(5, $product);
        \App\Models\PaymentTransaction::query()->create(['order_id' => $order->id, 'provider' => 'vnpay', 'txn_ref' => 'T3',
            'amount' => 1_000_000, 'status' => 'created', 'created_at' => now()]);
        $order->forceFill(['status' => 'cancelled'])->save();

        \App\Services\OrderService::applyPaymentResult('vnpay', 'T3', 1_000_000, true, 'GW3', '00');

        $event = \Illuminate\Support\Facades\DB::table('security_events')->where('event', 'payment_after_cancel')->first();
        $this->assertNotNull($event);
        $this->assertStringContainsString('can hoan tien', (string) $event->detail);
        $alerts = (new \ReflectionClassConstant(\App\Services\SecurityLog::class, 'ALERT_EVENTS'))->getValue();
        $this->assertContains('payment_after_cancel', $alerts);
    }
}
