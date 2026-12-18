<?php

namespace Tests\Feature\Admin;

use App\Models\Category;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Auth\CreatesAuthUsers;
use Tests\TestCase;

class AdminOrderTest extends TestCase
{
    use CreatesAuthUsers;
    use RefreshDatabase;

    public function test_invalid_status_transition_is_rejected(): void
    {
        $this->signIn($this->makeUser(['role' => 'admin', 'mfa_email' => true]));
        $order = Order::factory()->create(['status' => 'pending', 'payment_status' => 'unpaid']);

        $this->post(route('admin.order_update', ['code' => $order->order_code]), [
            'status' => 'completed',
            'payment_status' => 'unpaid',
        ])->assertRedirect();

        $this->assertSame('pending', $order->fresh()->status);
    }

    public function test_marking_paid_without_matching_transaction_is_rejected(): void
    {
        $this->signIn($this->makeUser(['role' => 'admin', 'mfa_email' => true]));
        $order = Order::factory()->create(['status' => 'pending', 'payment_method' => 'cod', 'payment_status' => 'unpaid']);

        $this->post(route('admin.order_update', ['code' => $order->order_code]), [
            'status' => 'paid',
            'payment_status' => 'paid',
        ])->assertRedirect();

        $fresh = $order->fresh();
        $this->assertSame('pending', $fresh->status);
        $this->assertSame('unpaid', $fresh->payment_status);
    }

    public function test_cancel_restores_stock_exactly_once(): void
    {
        $this->signIn($this->makeUser(['role' => 'admin', 'mfa_email' => true]));
        $product = Product::factory()->create(['category_id' => Category::factory()->create()->id, 'stock' => 10]);
        $order = Order::factory()->create(['status' => 'pending', 'payment_status' => 'unpaid']);

        $item = new OrderItem();
        $item->forceFill([
            'order_id' => $order->id,
            'product_id' => $product->id,
            'product_name' => $product->name,
            'unit_price' => 1000000,
            'quantity' => 2,
        ])->save();
        // Đơn đã trừ tồn kho khi tạo: 10 -> 8.
        $product->forceFill(['stock' => 8])->save();

        $url = route('admin.order_update', ['code' => $order->order_code]);
        $this->post($url, ['status' => 'cancelled', 'payment_status' => 'unpaid'])->assertRedirect();
        $this->assertSame(10, $product->fresh()->stock);

        $this->post($url, ['status' => 'cancelled', 'payment_status' => 'unpaid'])->assertRedirect();
        $this->assertSame(10, $product->fresh()->stock);
    }

    public function test_undecryptable_customer_field_fails_closed(): void
    {
        $this->signIn($this->makeUser(['role' => 'admin', 'mfa_email' => true]));
        $order = Order::factory()->create(['phone_enc' => 'khong-phai-ban-ma']);

        $this->get(route('admin.order_detail', ['code' => $order->order_code]))
            ->assertStatus(500)
            ->assertDontSee('khong-phai-ban-ma');
    }

    public function test_bank_confirmation_rejected_for_cod_order(): void
    {
        $this->signIn($this->makeUser(['role' => 'admin', 'mfa_email' => true]));
        $order = Order::factory()->create(['payment_method' => 'cod', 'payment_status' => 'unpaid']);

        $this->post(route('admin.order_confirm_bank', ['code' => $order->order_code]))->assertRedirect();

        $this->assertSame('unpaid', $order->fresh()->payment_status);
    }
}
