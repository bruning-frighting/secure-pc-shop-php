<?php

namespace Tests\Feature\Owasp2025;

use App\Models\Order;
use App\Models\Product;
use App\Services\Payments;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Auth\CreatesAuthUsers;
use Tests\TestCase;

/** A01:2025 Broken Access Control. */
class A01BrokenAccessControlTest extends TestCase
{
    use CreatesAuthUsers;
    use RefreshDatabase;

    public function test_customer_cannot_open_admin(): void
    {
        $customer = $this->makeUser();
        $this->signIn($customer);
        $product = Product::factory()->create(['category_id' => \App\Models\Category::factory()->create()->id]);

        $this->get(route('admin.dashboard'))->assertForbidden();
        $this->post(route('admin.product_toggle', ['pid' => $product->id]))->assertForbidden();

        $this->assertTrue($product->fresh()->is_active);
    }

    public function test_guest_is_redirected_from_admin_to_login(): void
    {
        $this->get(route('admin.dashboard'))->assertRedirect(route('auth.login'));
    }

    public function test_admin_without_2fa_is_sent_to_security_page(): void
    {
        config(['security.admin_require_2fa' => true]);
        $this->signIn($this->makeUser(['role' => 'admin', 'mfa_email' => false, 'totp_enabled' => false]));

        $this->get(route('admin.products'))->assertRedirect(route('account.security'));
    }

    public function test_member_cannot_read_another_members_order(): void
    {
        $owner = $this->makeUser();
        $order = Order::factory()->create(['user_id' => $owner->id]);

        $this->signIn($this->makeUser());

        $this->get(route('account.order_detail', ['code' => $order->order_code]))->assertNotFound();
    }

    public function test_guest_cannot_view_order_without_session(): void
    {
        $order = Order::factory()->create(['user_id' => null]);

        $this->get(route('account.order_detail', ['code' => $order->order_code]))
            ->assertRedirect(route('auth.login'));
    }

    public function test_mass_assignment_cannot_set_role(): void
    {
        $user = $this->makeUser(['phone' => '0912345678']);
        $this->signIn($user);

        $this->post(route('account.profile.store'), [
            'full_name' => 'Nguyễn Văn A',
            'phone' => '0912345678',
            'province' => '',
            'ward' => '',
            'street' => '',
            'role' => 'admin',
            'is_active' => '1',
            'session_version' => 99,
        ]);

        $fresh = $user->fresh();
        $this->assertSame('customer', $fresh->role);
        $this->assertFalse($fresh->is_admin);
    }

    public function test_mockpay_is_never_enabled_in_production(): void
    {
        config(['payments.mock.enabled' => true]);
        $this->app['env'] = 'production';

        $this->assertFalse(Payments::isMock());
    }
}
