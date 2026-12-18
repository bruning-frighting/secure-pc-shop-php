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

    /** Admin chỉ dùng mã qua email (cùng kênh với quên mật khẩu): đăng nhập vẫn phải qua mã, nhưng không vào được khu quản trị. */
    public function test_admin_with_only_email_codes_must_still_pass_otp_but_cannot_open_admin(): void
    {
        $admin = $this->makeUser(['role' => 'admin', 'mfa_email' => true]);

        $this->assertSame(['email'], $admin->mfa_methods);
        $this->assertFalse($admin->has_strong_mfa);
        $this->post(route('auth.login.store'), ['identifier' => $admin->email, 'password' => self::PASSWORD])
            ->assertRedirect(route('auth.login_2fa'));
        $this->assertGuest();

        $this->signIn($admin)->get(route('admin.dashboard'))->assertRedirect(route('account.security'));
    }

    /** Admin chưa có 2FA nào: vào khu quản trị cũng bị chặn. */
    public function test_admin_without_any_second_factor_cannot_open_admin(): void
    {
        $admin = $this->makeUser(['role' => 'admin']);

        $this->signIn($admin)->get(route('admin.dashboard'))->assertRedirect(route('account.security'));
    }

    public function test_admin_login_offers_only_strong_second_factors(): void
    {
        $admin = $this->makeUser(['role' => 'admin', 'mfa_email' => true, 'totp_enabled' => true]);

        $this->assertSame(['totp'], $admin->mfa_methods);
        $this->post(route('auth.login.store'), ['identifier' => $admin->email, 'password' => self::PASSWORD])
            ->assertRedirect(route('auth.login_2fa'));
        $this->post(route('auth.login_2fa.send'), ['method' => 'email'])->assertSessionHas('warning');
        $this->assertGuest();
    }

    /** Bật lại kiểm tra CSRF (Laravel tự tắt khi chạy test) để kiểm tra thật. */
    private function enforceCsrf(): void
    {
        $this->app->bind(\Illuminate\Foundation\Http\Middleware\PreventRequestForgery::class, fn ($app) => new class($app, $app['encrypter']) extends \Illuminate\Foundation\Http\Middleware\PreventRequestForgery
        {
            protected function runningUnitTests()
            {
                return false;
            }
        });
    }

    /** CSRF (CWE-352): form POST thiếu token hoặc sai token từ trang khác bị chặn 419 và ghi nhật ký. */
    public function test_post_without_or_with_wrong_csrf_token_is_rejected_and_logged(): void
    {
        $this->enforceCsrf();
        $user = $this->makeUser();
        $this->signIn($user);

        $this->post(route('account.logout_all'))->assertStatus(419)->assertDontSee('TokenMismatchException');
        $this->withSession(['_token' => 'token-that-dung'])
            ->withHeader('Sec-Fetch-Site', 'cross-site')
            ->post(route('account.logout_all'), ['_token' => 'token-gia-mao'])
            ->assertStatus(419);

        $this->assertSame(1, (int) $user->fresh()->session_version, 'Hành động không được thực hiện');
        $this->assertDatabaseHas('security_events', ['event' => 'csrf_failed']);
    }

    public function test_post_with_valid_csrf_token_is_accepted(): void
    {
        $this->enforceCsrf();
        $user = $this->makeUser();
        $this->signIn($user);

        $this->withSession(['_token' => 'token-that-dung'])
            ->post(route('account.logout_all'), ['_token' => 'token-that-dung'])
            ->assertRedirect(route('auth.login'));
        $this->assertSame(2, (int) $user->fresh()->session_version);
    }

    /** Chỉ IPN MoMo (máy chủ gọi máy chủ, đã ký HMAC) được miễn CSRF; nó vẫn bị chặn bởi chữ ký. */
    public function test_only_signed_momo_ipn_is_exempt_from_csrf(): void
    {
        $this->enforceCsrf();
        config(['payments.mock.enabled' => true, 'payments.mock.secret' => 'test-mock-secret-0123456789']);

        $this->postJson('/thanh-toan/momo/ipn', ['orderId' => 'X', 'signature' => 'sai'])->assertStatus(400);
        $this->post(route('auth.login.store'), ['identifier' => 'a@example.com', 'password' => 'x'])->assertStatus(419);
    }
}
