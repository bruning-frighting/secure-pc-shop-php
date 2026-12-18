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
        $this->signIn($this->makeUser(['role' => 'admin', 'totp_enabled' => true]));
        $order = Order::factory()->create(['status' => 'pending', 'payment_status' => 'unpaid']);

        $this->post(route('admin.order_update', ['code' => $order->order_code]), [
            'status' => 'completed',
            'payment_status' => 'unpaid',
        ])->assertRedirect();

        $this->assertSame('pending', $order->fresh()->status);
    }

    public function test_marking_paid_without_matching_transaction_is_rejected(): void
    {
        $this->signIn($this->makeUser(['role' => 'admin', 'totp_enabled' => true]));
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
        $this->signIn($this->makeUser(['role' => 'admin', 'totp_enabled' => true]));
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
        $this->signIn($this->makeUser(['role' => 'admin', 'totp_enabled' => true]));
        $order = Order::factory()->create(['phone_enc' => 'khong-phai-ban-ma']);

        $this->get(route('admin.order_detail', ['code' => $order->order_code]))
            ->assertStatus(500)
            ->assertDontSee('khong-phai-ban-ma');
    }

    public function test_bank_confirmation_rejected_for_cod_order(): void
    {
        $this->signIn($this->makeUser(['role' => 'admin', 'totp_enabled' => true]));
        $order = Order::factory()->create(['payment_method' => 'cod', 'payment_status' => 'unpaid']);

        $this->post(route('admin.order_confirm_bank', ['code' => $order->order_code]))->assertRedirect();

        $this->assertSame('unpaid', $order->fresh()->payment_status);
    }

    /** Hồi quy lỗi 3 (báo cáo III.6.2): đơn chuyển khoản không bao giờ xác nhận được vì thiếu giao dịch. */
    public function test_admin_can_confirm_bank_transfer_and_transaction_is_recorded(): void
    {
        $admin = $this->makeUser(['role' => 'admin', 'totp_enabled' => true]);
        $this->signIn($admin);
        $order = Order::factory()->create([
            'status' => 'awaiting_payment', 'payment_method' => 'bank', 'payment_status' => 'unpaid', 'total' => 2_500_000,
        ]);

        $this->post(route('admin.order_confirm_bank', ['code' => $order->order_code]))
            ->assertRedirect(route('admin.order_detail', $order->order_code));

        $fresh = $order->fresh();
        $this->assertSame('paid', $fresh->status);
        $this->assertSame('paid', $fresh->payment_status);
        $this->assertNotNull($fresh->paid_at);
        $this->assertDatabaseHas('payment_transactions', [
            'order_id' => $order->id, 'provider' => 'bank', 'status' => 'success', 'amount' => 2_500_000,
            'gateway_txn_no' => 'admin:'.$admin->id,
        ]);
        $this->assertDatabaseHas('security_events', ['event' => 'bank_transfer_confirmed', 'user_id' => $admin->id]);

        // Bấm lần hai: không tạo thêm giao dịch.
        $this->post(route('admin.order_confirm_bank', ['code' => $order->order_code]))->assertRedirect();
        $this->assertSame(1, \App\Models\PaymentTransaction::query()->where('order_id', $order->id)->count());
    }

    public function test_bank_confirmation_of_cancelled_order_records_nothing(): void
    {
        $this->signIn($this->makeUser(['role' => 'admin', 'totp_enabled' => true]));
        $order = Order::factory()->create(['status' => 'cancelled', 'payment_method' => 'bank', 'payment_status' => 'unpaid']);

        $this->post(route('admin.order_confirm_bank', ['code' => $order->order_code]))->assertRedirect();

        $this->assertSame('unpaid', $order->fresh()->payment_status);
        $this->assertSame(0, \App\Models\PaymentTransaction::query()->where('order_id', $order->id)->count());
    }

    /** F15: giao dịch "created"/"failed" hoặc sai số tiền không đủ để admin đánh dấu đã thanh toán. */
    public function test_unsuccessful_or_wrong_amount_transaction_cannot_justify_paid(): void
    {
        $this->signIn($this->makeUser(['role' => 'admin', 'totp_enabled' => true]));
        $order = Order::factory()->create([
            'status' => 'awaiting_payment', 'payment_method' => 'vnpay', 'payment_status' => 'unpaid', 'total' => 1_000_000,
        ]);
        $url = route('admin.order_update', ['code' => $order->order_code]);

        foreach ([['created', 1_000_000, 'R1'], ['failed', 1_000_000, 'R2'], ['success', 1_000, 'R3']] as [$status, $amount, $ref]) {
            \App\Models\PaymentTransaction::query()->create([
                'order_id' => $order->id, 'provider' => 'vnpay', 'txn_ref' => $order->order_code.$ref,
                'amount' => $amount, 'status' => $status,
            ]);
            $this->post($url, ['status' => 'paid', 'payment_status' => 'paid'])->assertRedirect();
            $this->assertSame('unpaid', $order->fresh()->payment_status, "giao dịch {$status}/{$amount} không được chấp nhận");
        }
    }
}
