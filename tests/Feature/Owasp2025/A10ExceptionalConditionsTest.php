<?php

namespace Tests\Feature\Owasp2025;

use App\Exceptions\OtpError;
use App\Services\Otp;
use App\Support\ImageUploader;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Mail;
use Tests\Feature\Auth\CreatesAuthUsers;
use Tests\TestCase;

/** OWASP Top 10:2025 A10 — Mishandling of Exceptional Conditions. */
class A10ExceptionalConditionsTest extends TestCase
{
    use CreatesAuthUsers;
    use RefreshDatabase;

    public function test_unhandled_exception_returns_generic_500_without_internals(): void
    {
        $response = $this->get('/__kiem-tra/loi');

        $response->assertStatus(500);
        $body = $response->getContent();
        $this->assertStringNotContainsString('Lỗi thử nghiệm', $body, 'Thông điệp lỗi nội bộ không được lộ ra client');
        $this->assertStringNotContainsString('RuntimeException', $body);
        $this->assertStringNotContainsString('Stack trace', $body);
        $this->assertStringNotContainsString('.php', $body, 'Đường dẫn file không được lộ');
    }

    public function test_unknown_route_returns_404_with_generic_page(): void
    {
        $response = $this->get('/khong-ton-tai-'.bin2hex(random_bytes(4)));

        $response->assertNotFound();
        $this->assertStringNotContainsString('NotFoundHttpException', $response->getContent());
    }

    public function test_wrong_method_returns_405_not_a_server_error(): void
    {
        $this->get('/dang-nhap/xac-thuc/gui-ma')->assertStatus(405);
    }

    public function test_customer_on_admin_area_is_refused_without_leaking_data(): void
    {
        $customer = $this->makeUser();

        $status = $this->signIn($customer)->get('/quan-tri/')->getStatusCode();

        $this->assertContains($status, [302, 403], 'Khách hàng không được vào khu quản trị');
    }

    public function test_repeated_login_attempts_are_throttled_with_429(): void
    {
        for ($i = 0; $i < 10; $i++) {
            $this->post(route('auth.login.store'), ['identifier' => 'x@example.com', 'password' => 'sai']);
        }

        $this->post(route('auth.login.store'), ['identifier' => 'x@example.com', 'password' => 'sai'])
            ->assertStatus(429);
    }

    /**
     * Mỗi route có bộ đếm riêng: dùng hết lượt tìm kiếm không làm khóa đăng nhập, và lượt đăng nhập sai
     * không "mượn" thời hạn 1 phút của tìm kiếm cho route quên mật khẩu (giới hạn theo giờ).
     */
    public function test_rate_limit_counters_are_separate_per_route(): void
    {
        for ($i = 0; $i < 15; $i++) {
            $this->get(route('shop.search', ['q' => 'ram']))->assertOk();
        }

        $this->post(route('auth.login.store'), ['identifier' => 'x@example.com', 'password' => 'sai'])
            ->assertStatus(302);

        for ($i = 0; $i < 5; $i++) {
            $this->post(route('auth.forgot.store'), ['identifier' => "ai{$i}@example.com"])->assertStatus(302);
        }
        $this->post(route('auth.forgot.store'), ['identifier' => 'ai9@example.com'])->assertStatus(429);

        // Hết 1 phút: giới hạn theo giờ của quên mật khẩu vẫn còn hiệu lực.
        $this->travel(2)->minutes();
        $this->post(route('auth.forgot.store'), ['identifier' => 'ai10@example.com'])->assertStatus(429);
    }

    public function test_malformed_json_to_payment_ipn_is_rejected_without_crash(): void
    {
        $response = $this->call('POST', route('checkout.momo_ipn') ?: '/thanh-toan/momo/ipn', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_ACCEPT' => 'application/json',
        ], '{"partnerCode": ');

        $this->assertGreaterThanOrEqual(400, $response->getStatusCode());
        $this->assertLessThan(500, $response->getStatusCode(), 'JSON hỏng phải trả 4xx, không phải 500');
    }

    public function test_malformed_passkey_payload_returns_client_error(): void
    {
        $customer = $this->makeUser();

        $response = $this->signIn($customer)->call('POST', route('passkey.register_finish'), [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_ACCEPT' => 'application/json',
        ], '{not json');

        $this->assertGreaterThanOrEqual(400, $response->getStatusCode());
        $this->assertLessThan(500, $response->getStatusCode());
    }

    public function test_oversized_or_invalid_image_is_refused_with_domain_exception(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        $file = UploadedFile::fake()->create('khong-phai-anh.png', 3 * 1024, 'image/png');
        ImageUploader::encode($file);
    }

    public function test_mail_delivery_failure_fails_closed_with_domain_error(): void
    {
        config([
            'mail.mailers.smtp.host' => 'smtp.example.test',
            'mail.mailers.smtp.username' => 'mailer',
            'mail.mailers.smtp.password' => 'mailer-secret',
        ]);
        Mail::shouldReceive('raw')->andThrow(new \RuntimeException('SMTP đóng kết nối'));

        $user = $this->makeUser();

        $this->expectException(OtpError::class);
        Otp::issue('login_2fa', 'email', $user->email, $user->id);
    }

    /** Dữ liệu cá nhân mã hóa bị sửa trong CSDL: trang lỗi chung (fail closed), ghi field_tamper để cảnh báo admin. */
    public function test_tampered_encrypted_field_fails_closed_and_is_logged(): void
    {
        $user = \App\Models\User::query()->forceCreate([
            'email' => 'tamper@example.com', 'full_name' => 'Nguyễn Văn A',
            'password_hash' => \App\Services\Passwords::hash('MatKhau!2025xyz'), 'email_verified' => true,
            'phone_enc' => 'v1:'.base64_encode(str_repeat('x', 40)), 'phone_hash' => str_repeat('a', 64),
            'phone_verified' => false, 'role' => 'customer', 'is_active' => true, 'failed_logins' => 0,
            'session_version' => 1, 'totp_enabled' => false, 'mfa_email' => false, 'mfa_sms' => false,
            'password_changed_at' => now(),
        ]);
        $this->actingAs($user)->withSession([
            \App\Http\Middleware\SessionGuard::KEY_AUTH_AT => time(),
            \App\Http\Middleware\SessionGuard::KEY_LAST_SEEN => time(),
            \App\Http\Middleware\SessionGuard::KEY_AUTH_SV => 1,
        ]);

        $this->get(route('account.security'))
            ->assertStatus(500)
            ->assertDontSee('DecryptionFailed')
            ->assertDontSee(str_repeat('x', 10));
        $this->assertDatabaseHas('security_events', ['event' => 'field_tamper', 'user_id' => $user->id]);
    }
}
