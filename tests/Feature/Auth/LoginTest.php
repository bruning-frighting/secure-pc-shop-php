<?php

namespace Tests\Feature\Auth;

use App\Models\SecurityEvent;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LoginTest extends TestCase
{
    use CreatesAuthUsers;
    use RefreshDatabase;

    private const GENERIC = 'Email/số điện thoại hoặc mật khẩu không đúng.';

    public function test_login_page_renders(): void
    {
        $this->get(route('auth.login'))->assertOk()->assertSee('Đăng nhập');
    }

    public function test_correct_password_logs_in_and_regenerates_session(): void
    {
        $user = $this->makeUser();
        $this->get(route('auth.login'));
        $before = session()->getId();

        $this->post(route('auth.login.store'), ['identifier' => $user->email, 'password' => self::PASSWORD])
            ->assertRedirect(route('shop.home'));

        $this->assertAuthenticatedAs($user);
        $this->assertNotSame($before, session()->getId());
    }

    public function test_wrong_password_and_unknown_email_return_identical_message(): void
    {
        $user = $this->makeUser();

        $this->post(route('auth.login.store'), ['identifier' => $user->email, 'password' => 'sai-mat-khau-123']);
        $wrongMessage = session('danger');

        $this->post(route('auth.login.store'), ['identifier' => 'nobody@example.com', 'password' => 'sai-mat-khau-123']);
        $unknownMessage = session('danger');

        $this->assertSame(self::GENERIC, $wrongMessage);
        $this->assertSame($wrongMessage, $unknownMessage);
        $this->assertGuest();
    }

    public function test_failed_login_is_logged_without_raw_email(): void
    {
        $this->makeUser(['email' => 'victim@example.com']);

        $this->post(route('auth.login.store'), ['identifier' => 'victim@example.com', 'password' => 'sai-mat-khau-123']);

        $event = SecurityEvent::query()->where('event', 'login_failed')->latest('id')->first();
        $this->assertNotNull($event);
        $this->assertStringNotContainsString('victim@example.com', (string) $event->detail);
    }

    public function test_account_locks_after_five_failures_and_rejects_correct_password(): void
    {
        $user = $this->makeUser();

        for ($i = 0; $i < 5; $i++) {
            $this->post(route('auth.login.store'), ['identifier' => $user->email, 'password' => 'sai-mat-khau-123']);
        }

        $this->assertNotNull($user->fresh()->locked_until);

        $this->post(route('auth.login.store'), ['identifier' => $user->email, 'password' => self::PASSWORD])
            ->assertSessionHas('danger', self::GENERIC);
        $this->assertGuest();
    }

    public function test_unverified_email_is_sent_to_verify_page(): void
    {
        $this->useArrayMailer();
        $user = $this->makeUser(['email_verified' => false]);

        $this->post(route('auth.login.store'), ['identifier' => $user->email, 'password' => self::PASSWORD])
            ->assertRedirect(route('auth.verify_email'));
        $this->assertGuest();
    }

    public function test_logout_requires_post_and_ends_session(): void
    {
        $user = $this->makeUser();
        $this->signIn($user);

        $this->get('/dang-xuat')->assertStatus(405);
        $this->post(route('auth.logout'))->assertRedirect();
        $this->assertGuest();
    }
}
