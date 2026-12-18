<?php

namespace Tests\Feature\Auth;

use App\Services\FieldCrypto;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PragmaRX\Google2FA\Google2FA;
use Tests\TestCase;

class TwoFactorTest extends TestCase
{
    use CreatesAuthUsers;
    use RefreshDatabase;

    private function userWithTotp(): array
    {
        $secret = (new Google2FA())->generateSecretKey();
        $user = $this->makeUser([
            'totp_enabled' => true,
            'totp_secret_enc' => FieldCrypto::encrypt($secret),
            'totp_last_counter' => null,
        ]);

        return [$user, $secret];
    }

    public function test_password_with_totp_goes_to_second_factor_page_before_login(): void
    {
        [$user] = $this->userWithTotp();

        $this->post(route('auth.login.store'), ['identifier' => $user->email, 'password' => self::PASSWORD])
            ->assertRedirect(route('auth.login_2fa'));
        $this->assertGuest();
    }

    public function test_valid_totp_code_completes_login(): void
    {
        [$user, $secret] = $this->userWithTotp();
        $this->post(route('auth.login.store'), ['identifier' => $user->email, 'password' => self::PASSWORD]);

        $this->post(route('auth.login_2fa.store'), ['code' => (new Google2FA())->getCurrentOtp($secret)])
            ->assertRedirect();
        $this->assertAuthenticatedAs($user);
    }

    public function test_totp_bruteforce_is_locked_even_when_starting_new_sessions(): void
    {
        [$user] = $this->userWithTotp();

        // Throttle theo IP dùng chung giữa login và 2FA; khóa theo tài khoản mới là thứ đang được kiểm thử.
        $this->withoutMiddleware(\Illuminate\Routing\Middleware\ThrottleRequests::class);
        for ($i = 0; $i < 6; $i++) {
            $this->post(route('auth.login.store'), ['identifier' => $user->email, 'password' => self::PASSWORD]);
            $this->post(route('auth.login_2fa.store'), ['code' => '000000']);
            $this->flushSession();
        }

        $this->post(route('auth.login.store'), ['identifier' => $user->email, 'password' => self::PASSWORD]);
        $this->post(route('auth.login_2fa.store'), ['code' => '000000'])
            ->assertSessionHas('danger', 'Nhập sai mã quá nhiều lần. Vui lòng đăng nhập lại.');
        $this->assertGuest();
    }
}
