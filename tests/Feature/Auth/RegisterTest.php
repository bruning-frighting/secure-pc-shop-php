<?php

namespace Tests\Feature\Auth;

use App\Models\SecurityEvent;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RegisterTest extends TestCase
{
    use CreatesAuthUsers;
    use RefreshDatabase;

    /** Bỏ phần khác nhau theo từng request (nonce CSP, token CSRF) và email người nhập để so sánh hai trang. */
    private function normalizePage(string $html, string $email): string
    {
        $html = str_replace($email, 'EMAIL', $html);
        $html = preg_replace('/nonce="[^"]*"/', 'nonce=""', $html) ?? $html;
        $html = preg_replace('/(name="csrf-token" content=)"[^"]*"/', '$1""', $html) ?? $html;

        return preg_replace('/(name="_token"[^>]*value=)"[^"]*"/', '$1""', $html) ?? $html;
    }

    private function payload(array $overrides = []): array
    {
        return array_merge([
            'full_name' => 'Trần Thị Bình',
            'email' => 'binh' . uniqid() . '@example.com',
            'phone' => '0987654321',
            'password' => self::PASSWORD,
            'confirm' => self::PASSWORD,
            'agree' => '1',
            'website' => '',
        ], $overrides);
    }

    public function test_register_creates_unverified_customer_and_ignores_mass_assignment(): void
    {
        $this->useArrayMailer();
        $data = $this->payload(['role' => 'admin', 'is_admin' => '1', 'email_verified' => '1']);

        $this->post(route('auth.register.store'), $data)->assertRedirect(route('auth.verify_email'));

        $user = User::query()->where('email', $data['email'])->firstOrFail();
        $this->assertFalse((bool) $user->email_verified);
        $this->assertSame('customer', $user->role);
        $this->assertNotSame(self::PASSWORD, $user->password_hash);
    }

    public function test_honeypot_filled_is_blocked_and_logged(): void
    {
        $data = $this->payload(['website' => 'http://bot.example']);

        $this->post(route('auth.register.store'), $data)->assertRedirect(route('auth.login'));

        $this->assertNull(User::query()->where('email', $data['email'])->first());
        $this->assertTrue(SecurityEvent::query()->where('event', 'bot_register_blocked')->exists());
    }

    /**
     * A07 chống dò tài khoản: đăng ký bằng email/SĐT đã có trả lời GIỐNG HỆT đăng ký mới (sang bước nhập mã),
     * không tạo/sửa tài khoản, chủ tài khoản nhận email thông báo và mã nào cũng không xác minh được.
     */
    public function test_duplicate_email_is_indistinguishable_and_changes_nothing(): void
    {
        $this->useArrayMailer();
        $existing = $this->makeUser(['email' => 'taken@example.com']);

        $fresh = $this->post(route('auth.register.store'), $this->payload(['email' => 'moi@example.com', 'phone' => '0922222222']));
        $freshPage = $this->get(route('auth.verify_email'));

        \App\Services\Notify::$outbox = [];
        $this->flushSession();
        $dup = $this->post(route('auth.register.store'), $this->payload([
            'email' => 'taken@example.com',
            'phone' => '0911111111',
        ]));
        $dupPage = $this->get(route('auth.verify_email'));

        $this->assertSame($fresh->getStatusCode(), $dup->getStatusCode());
        $this->assertSame($fresh->headers->get('Location'), $dup->headers->get('Location'));
        $dup->assertSessionMissing('warning')->assertSessionMissing('danger');
        $this->assertSame(
            $this->normalizePage((string) $freshPage->getContent(), 'moi@example.com'),
            $this->normalizePage((string) $dupPage->getContent(), 'taken@example.com'),
            'Trang nhập mã của đăng ký trùng phải giống hệt đăng ký mới'
        );

        $this->assertSame(1, User::query()->where('email', 'taken@example.com')->count());
        $this->assertTrue(\App\Services\Passwords::verify(self::PASSWORD, $existing->fresh()->password_hash));

        // Chủ tài khoản được báo, người đăng ký không nhận được mã nào.
        $this->assertCount(1, \App\Services\Notify::$outbox);
        $this->assertSame('taken@example.com', \App\Services\Notify::$outbox[0]['to']);
        $this->assertStringNotContainsString('Mã xác thực', \App\Services\Notify::$outbox[0]['subject']);

        $this->post(route('auth.verify_email.store'), ['code' => '123456'])->assertSessionHas('danger');
        $this->assertGuest();
        $this->assertTrue(SecurityEvent::query()->where('event', 'register_duplicate')->exists());
    }

    public function test_duplicate_phone_is_also_indistinguishable(): void
    {
        $this->useArrayMailer();
        $this->makeUser(['email' => 'chu@example.com', 'phone' => '0933333333']);

        $this->post(route('auth.register.store'), $this->payload(['email' => 'khac@example.com', 'phone' => '0933333333']))
            ->assertRedirect(route('auth.verify_email'))
            ->assertSessionMissing('warning');

        $this->assertNull(User::query()->where('email', 'khac@example.com')->first());
    }

    public function test_successful_registration_is_logged(): void
    {
        $this->useArrayMailer();
        $data = $this->payload();

        $this->post(route('auth.register.store'), $data)->assertRedirect(route('auth.verify_email'));

        $user = User::query()->where('email', $data['email'])->firstOrFail();
        $this->assertTrue(SecurityEvent::query()->where('event', 'register')->where('user_id', $user->id)->exists());
        $this->assertFalse(SecurityEvent::query()->where('detail', 'like', '%'.$data['email'].'%')->exists(), 'Email không được ghi nguyên văn');
    }

    public function test_correct_email_code_verifies_account(): void
    {
        $this->useArrayMailer();
        $data = $this->payload();
        $this->post(route('auth.register.store'), $data);

        $this->post(route('auth.verify_email.store'), ['code' => $this->lastOtpCode()])
            ->assertRedirect();

        $this->assertTrue((bool) User::query()->where('email', $data['email'])->value('email_verified'));
    }

    public function test_wrong_email_code_is_rejected(): void
    {
        $this->useArrayMailer();
        $data = $this->payload();
        $this->post(route('auth.register.store'), $data);

        $this->post(route('auth.verify_email.store'), ['code' => '000000'])
            ->assertSessionHas('danger');

        $this->assertFalse((bool) User::query()->where('email', $data['email'])->value('email_verified'));
    }

    /** Bấm "gửi lại mã" ngay sau khi đăng ký: email mới và email đã có tài khoản đều thấy cùng cảnh báo "đợi". */
    public function test_resend_cooldown_is_identical_for_new_and_existing_email(): void
    {
        $this->useArrayMailer();
        $this->makeUser(['email' => 'taken@example.com']);

        $this->post(route('auth.register.store'), $this->payload(['email' => 'new@example.com', 'phone' => '0922222222']));
        $real = $this->post(route('auth.verify_email.resend'));
        $this->flushSession();
        $this->post(route('auth.register.store'), $this->payload(['email' => 'taken@example.com', 'phone' => '0933333333']));
        $decoy = $this->post(route('auth.verify_email.resend'));

        $this->assertSame($real->getSession()->get('warning'), $decoy->getSession()->get('warning'));
        $this->assertNotNull($decoy->getSession()->get('warning'));
        $this->assertSame($real->getSession()->get('info'), $decoy->getSession()->get('info'));
    }

    /** Đăng ký trùng nhiều lần chỉ gửi tối đa 1 thư báo/giờ cho chủ tài khoản (không làm ngập hộp thư). */
    public function test_duplicate_registration_notice_is_rate_limited_per_owner(): void
    {
        $this->useArrayMailer();
        $this->makeUser(['email' => 'chu@example.com']);

        for ($i = 0; $i < 3; $i++) {
            $this->flushSession();
            $this->post(route('auth.register.store'), $this->payload(['email' => 'chu@example.com', 'phone' => '094444444'.$i]));
        }

        $notices = array_filter(\App\Services\Notify::$outbox, fn ($m) => $m['to'] === 'chu@example.com');
        $this->assertCount(1, $notices);
    }
}
