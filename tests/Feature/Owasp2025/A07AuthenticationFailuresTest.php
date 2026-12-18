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
        $this->withoutMiddleware(\App\Http\Middleware\ThrottlePerRoute::class);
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

    private function passkeyFor(\App\Models\User $user): \App\Models\WebAuthnCredential
    {
        return \App\Models\WebAuthnCredential::query()->create([
            'user_id' => $user->id, 'credential_id' => 'cred-'.uniqid(), 'public_key' => 'pk',
            'sign_count' => 0, 'name' => 'Laptop', 'is_active' => true, 'created_at' => now(),
        ]);
    }

    /** F9: hash giả dùng cho nhánh "không có tài khoản" là hằng số Argon2id cùng tham số, chỉ tốn 1 lần verify. */
    public function test_dummy_hash_is_a_constant_argon2id_with_production_cost(): void
    {
        $hash = (new \ReflectionClassConstant(\App\Services\Passwords::class, 'DUMMY_HASH'))->getValue();
        $info = password_get_info($hash);

        $this->assertSame('argon2id', $info['algoName']);
        $this->assertFalse(\App\Services\Passwords::needsRehash($hash), 'Hash giả phải cùng tham số với hash thật');
        $source = (string) file_get_contents(app_path('Services/Passwords.php'));
        preg_match('/function dummyVerify\(\)[^{]*\{(.*?)\n    \}/s', $source, $m);
        $this->assertStringNotContainsString('password_hash', $m[1] ?? 'x', 'dummyVerify không được băm lại mỗi request');
    }

    public function test_disabled_account_gets_the_generic_failure(): void
    {
        $user = $this->makeUser(['is_active' => false]);

        $this->post(route('auth.login.store'), ['identifier' => $user->email, 'password' => self::PASSWORD])
            ->assertSessionHas('danger');
        $this->assertGuest();
    }

    /** Không đăng nhập được bằng SĐT chưa xác minh (ai cũng có thể khai số của người khác khi đăng ký). */
    public function test_login_by_phone_requires_verified_phone(): void
    {
        $this->makeUser(['phone' => '0944444444', 'phone_verified' => false]);
        $this->post(route('auth.login.store'), ['identifier' => '0944444444', 'password' => self::PASSWORD]);
        $this->assertGuest();

        $verified = $this->makeUser(['phone' => '0955555555', 'phone_verified' => true]);
        $this->post(route('auth.login.store'), ['identifier' => '0955555555', 'password' => self::PASSWORD]);
        $this->assertAuthenticatedAs($verified);
    }

    /** Quên mật khẩu: tài khoản có hay không đều nhận cùng phản hồi, kể cả khi bấm gửi lại liên tục. */
    public function test_forgot_password_response_is_identical_for_known_and_unknown_accounts(): void
    {
        $this->useArrayMailer();
        $user = $this->makeUser(['email' => 'co-that@example.com']);

        $known = $this->post(route('auth.forgot.store'), ['identifier' => 'co-that@example.com']);
        $knownAgain = $this->post(route('auth.forgot.store'), ['identifier' => 'co-that@example.com']);
        $unknown = $this->post(route('auth.forgot.store'), ['identifier' => 'khong-co@example.com']);

        foreach ([$known, $knownAgain, $unknown] as $response) {
            $response->assertRedirect(route('auth.reset_password'))
                ->assertSessionMissing('warning')
                ->assertSessionMissing('danger');
            $this->assertSame($known->getSession()->get('info'), $response->getSession()->get('info'));
        }
        $this->assertCount(1, \App\Services\Notify::$outbox, 'Chỉ tài khoản thật nhận đúng 1 mã');
        $this->assertSame($user->email, \App\Services\Notify::$outbox[0]['to']);
    }

    /** Đoán mã đặt lại mật khẩu bị giới hạn THEO TÀI KHOẢN: đổi IP / xin mã mới cũng không đoán tiếp được. */
    public function test_reset_code_guessing_is_limited_per_account(): void
    {
        $this->withoutMiddleware(\App\Http\Middleware\ThrottlePerRoute::class);
        $this->useArrayMailer();
        $user = $this->makeUser(['email' => 'nan-nhan@example.com']);
        $newPassword = 'MatKhauMoi!2026abc';

        for ($round = 0; $round < 2; $round++) {
            $this->travel(2)->minutes();
            $this->post(route('auth.forgot.store'), ['identifier' => $user->email]);
            for ($i = 0; $i < 5; $i++) {
                $this->post(route('auth.reset_password.store'), ['code' => '000000', 'password' => $newPassword, 'confirm' => $newPassword]);
            }
        }
        $this->assertDatabaseHas('security_events', ['event' => 'password_reset_locked', 'user_id' => $user->id]);

        // Đã khóa: mã ĐÚNG mới xin cũng không dùng được, mã đang chờ bị hủy.
        $this->travel(2)->minutes();
        \App\Services\Notify::$outbox = [];
        $this->post(route('auth.forgot.store'), ['identifier' => $user->email])->assertRedirect(route('auth.reset_password'));
        $this->assertSame([], \App\Services\Notify::$outbox, 'Đang khóa thì không gửi mã mới');
        $this->assertTrue(\App\Services\Passwords::verify(self::PASSWORD, $user->fresh()->password_hash));
    }

    /** Mật khẩu mới / mã không được lưu vào session khi đặt lại mật khẩu thất bại. */
    public function test_failed_reset_does_not_flash_new_password_into_session(): void
    {
        $this->useArrayMailer();
        $user = $this->makeUser();
        $this->post(route('auth.forgot.store'), ['identifier' => $user->email]);

        $secret = 'BiMat!Moi2026xyz';
        $response = $this->post(route('auth.reset_password.store'), ['code' => '000000', 'password' => $secret, 'confirm' => $secret]);

        $old = (array) $response->getSession()->get('_old_input', []);
        $this->assertArrayNotHasKey('password', $old);
        $this->assertArrayNotHasKey('confirm', $old);
        $this->assertArrayNotHasKey('code', $old);
    }

    /** Mã xác minh gửi tới SĐT cũ không xác minh được SĐT mới (mã gắn với đích nhận). */
    public function test_phone_code_sent_to_old_number_cannot_verify_new_number(): void
    {
        $this->useArrayMailer();
        $user = $this->makeUser(['phone' => '0966666666']);
        $this->signIn($user);

        $this->post(route('account.verify_phone.send'))->assertRedirect();
        $code = $this->lastOtpCode();
        $otpId = (int) session('verify_phone_otp');

        $this->post(route('account.profile.store'), [
            'full_name' => 'Nguyễn Văn A', 'phone' => '0977777777', 'current_password' => self::PASSWORD,
        ])->assertRedirect(route('account.profile'));
        $this->assertNull(session('verify_phone_otp'), 'Đổi SĐT phải hủy mã đang chờ');

        // Kể cả khi kẻ tấn công giữ lại id mã cũ trong session:
        $this->withSession(['verify_phone_otp' => $otpId])
            ->post(route('account.verify_phone.store'), ['code' => $code]);
        $this->assertFalse((bool) $user->fresh()->phone_verified);
    }

    public function test_passkey_counts_as_second_factor_at_login(): void
    {
        $user = $this->makeUser();
        $this->passkeyFor($user);

        $this->assertSame(['passkey'], $user->fresh()->mfa_methods);
        $this->post(route('auth.login.store'), ['identifier' => $user->email, 'password' => self::PASSWORD])
            ->assertRedirect(route('auth.login_2fa'));
        $this->assertGuest();
    }

    public function test_passkey_registration_and_removal_require_current_password(): void
    {
        $user = $this->makeUser();
        $this->signIn($user);

        $this->postJson(route('passkey.register_begin'), ['password' => 'sai-mat-khau'])->assertStatus(403);
        $this->postJson(route('passkey.register_begin'), [])->assertStatus(403);
        $this->postJson(route('passkey.register_begin'), ['password' => self::PASSWORD])
            ->assertOk()->assertJsonStructure(['challenge']);

        $key = $this->passkeyFor($user);
        $this->post(route('account.passkey.remove', ['cid' => $key->id]), ['password' => 'sai-mat-khau'])->assertRedirect();
        $this->assertTrue((bool) $key->fresh()->is_active);
        $this->post(route('account.passkey.remove', ['cid' => $key->id]), ['password' => self::PASSWORD])->assertRedirect();
        $this->assertFalse((bool) $key->fresh()->is_active);
    }

    public function test_enabling_totp_requires_current_password(): void
    {
        $user = $this->makeUser();
        $this->signIn($user);
        $this->get(route('account.totp_setup'))->assertOk();
        $code = (new \PragmaRX\Google2FA\Google2FA())->getCurrentOtp((string) session('totp_setup_secret'));

        $this->post(route('account.totp_setup.store'), ['code' => $code, 'password' => 'sai-mat-khau']);
        $this->assertFalse((bool) $user->fresh()->totp_enabled);

        $this->post(route('account.totp_setup.store'), ['code' => $code, 'password' => self::PASSWORD]);
        $this->assertTrue((bool) $user->fresh()->totp_enabled);
    }

    public function test_passkey_javascript_sends_the_csrf_header_laravel_reads(): void
    {
        $js = (string) file_get_contents(public_path('js/app.js'));

        $this->assertStringContainsString('"X-CSRF-TOKEN"', $js);
        $this->assertStringNotContainsString('X-CSRFToken', $js);
    }

    /** Luật "mật khẩu không chứa tên email" ở bước đặt lại không làm lộ tài khoản có tồn tại hay không. */
    public function test_reset_password_policy_response_does_not_reveal_account(): void
    {
        $this->useArrayMailer();
        $this->makeUser(['email' => 'knownuser@example.com']);

        $this->post(route('auth.forgot.store'), ['identifier' => 'knownuser@example.com']);
        $known = $this->post(route('auth.reset_password.store'), ['code' => '000000', 'password' => 'Knownuser!2025xyzQ', 'confirm' => 'Knownuser!2025xyzQ']);
        $this->flushSession();
        $this->post(route('auth.forgot.store'), ['identifier' => 'ghostuser@example.com']);
        $unknown = $this->post(route('auth.reset_password.store'), ['code' => '000000', 'password' => 'Ghostuser!2025xyzQ', 'confirm' => 'Ghostuser!2025xyzQ']);

        $known->assertSessionHasErrors('password');
        $unknown->assertSessionHasErrors('password');
        $this->assertSame(
            $known->getSession()->get('errors')->get('password'),
            $unknown->getSession()->get('errors')->get('password'),
        );
    }

    /** Khi bị khóa đặt lại mật khẩu, chủ tài khoản được báo qua email (biết vì sao không nhận được mã). */
    public function test_reset_lock_notifies_account_owner(): void
    {
        $this->withoutMiddleware(\App\Http\Middleware\ThrottlePerRoute::class);
        $this->useArrayMailer();
        $user = $this->makeUser(['email' => 'chu-tk@example.com']);
        $this->post(route('auth.forgot.store'), ['identifier' => $user->email]);
        for ($i = 0; $i < 10; $i++) {
            $this->post(route('auth.reset_password.store'), ['code' => '000000', 'password' => 'MatKhauMoi!2026abc', 'confirm' => 'MatKhauMoi!2026abc']);
        }

        $subjects = array_column(array_filter(\App\Services\Notify::$outbox, fn ($m) => $m['to'] === $user->email), 'subject');
        $this->assertContains('Tạm khóa đặt lại mật khẩu', $subjects);
    }

    /** Các thao tác bắt nhập lại mật khẩu dùng chung một hạn mức theo tài khoản (không cộng dồn giữa các route). */
    public function test_reauth_attempts_share_one_budget_across_routes(): void
    {
        $user = $this->makeUser();
        $this->signIn($user);

        for ($i = 0; $i < 10; $i++) {
            $this->postJson(route('passkey.register_begin'), ['password' => 'sai-'.$i]);
        }
        $this->post(route('account.change_password.store'), [
            'current_password' => 'sai', 'password' => 'MatKhauMoi!2026abc', 'confirm' => 'MatKhauMoi!2026abc',
        ])->assertStatus(429);
    }
}
