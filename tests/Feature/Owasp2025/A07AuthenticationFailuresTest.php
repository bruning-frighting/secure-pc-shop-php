<?php

namespace Tests\Feature\Owasp2025;

use App\Models\SecurityEvent;
use App\Services\FieldCrypto;
use App\Services\Totp;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PragmaRX\Google2FA\Google2FA;
use Tests\Feature\Auth\CreatesAuthUsers;
use Tests\TestCase;

/** OWASP Top 10:2025 A07 — Authentication Failures. */
class A07AuthenticationFailuresTest extends TestCase
{
    use CreatesAuthUsers;
    use RefreshDatabase;

    private const GENERIC = 'Email/số điện thoại hoặc mật khẩu không đúng.';

    public function test_unknown_user_and_wrong_password_get_identical_response(): void
    {
        $user = $this->makeUser();

        $this->post(route('auth.login.store'), ['identifier' => $user->email, 'password' => 'sai-mat-khau-123'])
            ->assertRedirect();
        $wrongMessage = session('danger');

        $this->post(route('auth.login.store'), ['identifier' => 'nobody@example.com', 'password' => 'sai-mat-khau-123'])
            ->assertRedirect();
        $unknownMessage = session('danger');

        $this->assertSame(self::GENERIC, $wrongMessage);
        $this->assertSame($wrongMessage, $unknownMessage);
    }

    public function test_locked_account_rejects_even_correct_password(): void
    {
        $user = $this->makeUser();
        for ($i = 0; $i < 5; $i++) {
            $this->post(route('auth.login.store'), ['identifier' => $user->email, 'password' => 'sai-mat-khau-123']);
        }

        $this->post(route('auth.login.store'), ['identifier' => $user->email, 'password' => self::PASSWORD])
            ->assertSessionHas('danger', self::GENERIC);
        $this->assertGuest();
    }

    public function test_totp_code_cannot_be_brute_forced_across_new_sessions(): void
    {
        $secret = (new Google2FA())->generateSecretKey();
        $user = $this->makeUser([
            'totp_enabled' => true,
            'totp_secret_enc' => FieldCrypto::encrypt($secret),
        ]);

        // Throttle theo IP dùng chung giữa login và 2FA; khóa theo tài khoản mới là thứ đang được kiểm thử.
        $this->withoutMiddleware(\Illuminate\Routing\Middleware\ThrottleRequests::class);
        for ($i = 0; $i < 6; $i++) {
            $this->post(route('auth.login.store'), ['identifier' => $user->email, 'password' => self::PASSWORD]);
            $this->post(route('auth.login_2fa.store'), ['code' => '000000']);
            $this->flushSession();
        }

        $this->assertTrue(Totp::isLocked($user->fresh()));
        $this->assertGuest();
    }

    public function test_login_failure_is_logged_without_raw_identifier(): void
    {
        $this->post(route('auth.login.store'), ['identifier' => 'secret-victim@example.com', 'password' => 'sai-mat-khau-123']);

        $event = SecurityEvent::query()->where('event', 'login_failed')->latest('id')->first();
        $this->assertNotNull($event);
        $this->assertStringNotContainsString('secret-victim@example.com', (string) $event->detail);
    }

    public function test_session_from_before_password_change_is_revoked(): void
    {
        $user = $this->makeUser();
        $this->signIn($user);
        $user->forceFill(['session_version' => 2])->save();

        $this->get(route('account.profile'))->assertRedirect(route('auth.login'));
    }

    public function test_passkey_auth_finish_without_begin_is_rejected(): void
    {
        $this->postJson(route('auth.passkey_login_finish'), ['id' => 'x', 'response' => []])
            ->assertStatus(400);
        $this->assertGuest();
    }
}
