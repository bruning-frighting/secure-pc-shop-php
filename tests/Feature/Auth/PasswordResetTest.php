<?php

namespace Tests\Feature\Auth;

use App\Models\OtpCode;
use App\Services\Passwords;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PasswordResetTest extends TestCase
{
    use CreatesAuthUsers;
    use RefreshDatabase;

    public function test_reset_via_unverified_phone_sends_nothing(): void
    {
        $this->useArrayMailer();
        $user = $this->makeUser(['phone' => '0912345678', 'phone_verified' => false]);

        $this->post(route('auth.forgot.store'), ['identifier' => '0912345678'])
            ->assertRedirect(route('auth.reset_password'));

        $this->assertSame(0, OtpCode::query()->where('user_id', $user->id)->count());
    }

    public function test_reset_with_correct_code_changes_password_and_revokes_sessions(): void
    {
        $this->useArrayMailer();
        $user = $this->makeUser();
        $this->post(route('auth.forgot.store'), ['identifier' => $user->email]);

        $this->post(route('auth.reset_password.store'), [
            'code' => $this->lastOtpCode(),
            'password' => 'MatKhauMoi!2025abc',
            'confirm' => 'MatKhauMoi!2025abc',
        ])->assertRedirect(route('auth.login'));

        $fresh = $user->fresh();
        $this->assertTrue(Passwords::verify('MatKhauMoi!2025abc', $fresh->password_hash));
        $this->assertSame(2, $fresh->session_version);
        $this->assertNull($fresh->locked_until);
    }

    public function test_reset_with_wrong_code_keeps_old_password(): void
    {
        $this->useArrayMailer();
        $user = $this->makeUser();
        $this->post(route('auth.forgot.store'), ['identifier' => $user->email]);

        $this->post(route('auth.reset_password.store'), [
            'code' => '000000',
            'password' => 'MatKhauMoi!2025abc',
            'confirm' => 'MatKhauMoi!2025abc',
        ])->assertSessionHas('danger');

        $fresh = $user->fresh();
        $this->assertTrue(Passwords::verify(self::PASSWORD, $fresh->password_hash));
        $this->assertFalse(Passwords::verify('MatKhauMoi!2025abc', $fresh->password_hash));
        $this->assertSame(1, $fresh->session_version);
    }

    public function test_forgot_for_unknown_account_gives_same_redirect(): void
    {
        $this->post(route('auth.forgot.store'), ['identifier' => 'khong-ton-tai@example.com'])
            ->assertRedirect(route('auth.reset_password'));
    }
}
