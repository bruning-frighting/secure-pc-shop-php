<?php

namespace Tests\Feature\Admin;

use App\Models\SecurityEvent;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Auth\CreatesAuthUsers;
use Tests\TestCase;

class AdminUserAndLogTest extends TestCase
{
    use CreatesAuthUsers;
    use RefreshDatabase;

    public function test_admin_cannot_lock_own_account(): void
    {
        $admin = $this->makeUser(['role' => 'admin', 'totp_enabled' => true]);
        $this->signIn($admin);

        $this->post(route('admin.user_toggle', ['uid' => $admin->id]))->assertRedirect();

        $this->assertTrue($admin->fresh()->is_active);
    }

    public function test_admin_cannot_lock_another_admin(): void
    {
        $this->signIn($this->makeUser(['role' => 'admin', 'totp_enabled' => true]));
        $other = $this->makeUser(['role' => 'admin', 'totp_enabled' => true]);

        $this->post(route('admin.user_toggle', ['uid' => $other->id]))->assertRedirect();

        $this->assertTrue($other->fresh()->is_active);
    }

    public function test_locking_customer_bumps_session_version_and_clears_lockout(): void
    {
        $this->signIn($this->makeUser(['role' => 'admin', 'totp_enabled' => true]));
        $customer = $this->makeUser(['failed_logins' => 5, 'session_version' => 3]);

        $this->post(route('admin.user_toggle', ['uid' => $customer->id]))->assertRedirect(route('admin.users'));

        $fresh = $customer->fresh();
        $this->assertFalse($fresh->is_active);
        $this->assertSame(4, (int) $fresh->session_version);
        $this->assertSame(0, (int) $fresh->failed_logins);
    }

    public function test_log_page_shows_security_events(): void
    {
        $this->signIn($this->makeUser(['role' => 'admin', 'totp_enabled' => true]));

        $event = new SecurityEvent();
        $event->forceFill([
            'event' => 'login_failed',
            'ip' => '203.0.113.7',
            'detail' => 'test',
            'created_at' => now(),
        ])->save();

        $this->get(route('admin.logs'))
            ->assertOk()
            ->assertSee('Đăng nhập sai mật khẩu')
            ->assertSee('203.0.113.7');
    }
}
