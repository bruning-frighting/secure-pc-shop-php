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

    public function test_duplicate_email_is_refused_without_creating_or_changing_account(): void
    {
        $existing = $this->makeUser(['email' => 'taken@example.com']);

        $this->post(route('auth.register.store'), $this->payload([
            'email' => 'taken@example.com',
            'phone' => '0911111111',
        ]))->assertSessionHas('warning', 'Email hoặc số điện thoại đã được dùng cho một tài khoản khác. Vui lòng đăng nhập hoặc dùng chức năng Quên mật khẩu.');

        $this->assertSame(1, User::query()->where('email', 'taken@example.com')->count());
        $this->assertTrue(\App\Services\Passwords::verify(self::PASSWORD, $existing->fresh()->password_hash));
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
}
