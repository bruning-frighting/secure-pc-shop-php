<?php

namespace Tests\Feature\Owasp2025;

use App\Models\SecurityEvent;
use App\Models\User;
use App\Services\Notify;
use App\Services\SecurityLog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Auth\CreatesAuthUsers;
use Tests\TestCase;

/** OWASP Top 10:2025 A09 — Security Logging & Alerting Failures. */
class A09LoggingAlertingTest extends TestCase
{
    use CreatesAuthUsers;
    use RefreshDatabase;

    /** Sự kiện bắt buộc theo PLAN §A09: thiếu cái nào là lỗ hổng ghi nhật ký. */
    private const REQUIRED_EVENTS = [
        'login_failed', 'account_locked', '2fa_failed', 'csrf_failed', 'access_denied',
        'payment_bad_signature', 'payment_amount_mismatch', 'field_tamper',
    ];

    protected function setUp(): void
    {
        parent::setUp();
        $this->useArrayMailer();
    }

    public function test_failed_login_is_recorded_without_full_identifier(): void
    {
        $user = $this->makeUser(['email' => 'nguoi.dung.bi.mat@example.com']);

        $this->post(route('auth.login.store'), ['identifier' => $user->email, 'password' => 'sai-mat-khau-123'])
            ->assertRedirect();

        $event = SecurityEvent::query()->where('event', 'login_failed')->latest('id')->first();
        $this->assertNotNull($event, 'Đăng nhập sai phải được ghi vào security_events');
        $this->assertStringNotContainsString('nguoi.dung.bi.mat@example.com', (string) $event->detail);
        $this->assertStringNotContainsString('sai-mat-khau-123', (string) $event->detail);
    }

    public function test_identifiers_are_masked_before_logging(): void
    {
        $this->assertSame('ng***@example.com', SecurityLog::mask('nguoi@example.com'));
        $this->assertSame('a***@example.com', SecurityLog::mask('a@example.com'));
        $this->assertSame('012****789', SecurityLog::mask('0123456789'));
        $this->assertSame('****', SecurityLog::mask('123'));
    }

    public function test_control_characters_cannot_forge_log_lines(): void
    {
        SecurityLog::event("login\nFAKE", "dòng 1\r\nSECURITY admin_granted user=1");

        $event = SecurityEvent::query()->latest('id')->first();
        $this->assertSame('loginFAKE', $event->event);
        $this->assertStringNotContainsString("\n", (string) $event->detail);
        $this->assertStringNotContainsString("\r", (string) $event->detail);
    }

    public function test_every_required_security_event_is_emitted_by_application_code(): void
    {
        $source = '';
        $iterator = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(base_path('app')));
        foreach ($iterator as $file) {
            if ($file->isFile() && $file->getExtension() === 'php') {
                $source .= (string) file_get_contents($file->getPathname());
            }
        }

        $missing = [];
        foreach (self::REQUIRED_EVENTS as $event) {
            if (! preg_match('/SecurityLog::event\(\s*\'' . preg_quote($event, '/') . '\'/', $source)) {
                $missing[] = $event;
            }
        }

        $this->assertSame([], $missing, 'Thiếu sự kiện bảo mật trong code: '.implode(', ', $missing));
    }

    public function test_critical_event_sends_alert_email_once_per_cooldown(): void
    {
        config(['security.alert_email' => 'soc@example.com', 'security.alert_cooldown_seconds' => 600]);

        SecurityLog::event('payment_bad_signature', 'chữ ký sai');
        SecurityLog::event('payment_bad_signature', 'chữ ký sai lần 2');

        $alerts = array_values(array_filter(Notify::$outbox, fn ($m) => str_contains($m['subject'], 'payment_bad_signature')));
        $this->assertCount(1, $alerts, 'Cảnh báo cùng loại phải bị chặn trong thời gian cooldown');
        $this->assertSame('soc@example.com', $alerts[0]['to']);
    }

    public function test_login_flood_raises_alert_after_threshold(): void
    {
        config([
            'security.alert_email' => 'soc@example.com',
            'security.alert_login_flood_threshold' => 20,
            'security.alert_login_flood_window_minutes' => 5,
        ]);

        for ($i = 0; $i < 20; $i++) {
            SecurityLog::event('login_failed', "thử $i");
        }

        $flood = array_filter(Notify::$outbox, fn ($m) => str_contains($m['subject'], 'login_flood'));
        $this->assertNotEmpty($flood, 'Phải cảnh báo khi có 20 lần đăng nhập sai trong 5 phút');
    }

    public function test_security_logs_are_visible_only_to_admins_with_2fa(): void
    {
        $guestStatus = $this->get(route('admin.logs'))->getStatusCode();
        $this->assertContains($guestStatus, [302, 403], 'Khách vãng lai không được xem nhật ký');

        $customer = $this->makeUser();
        $customerStatus = $this->signIn($customer)->get(route('admin.logs'))->getStatusCode();
        $this->assertContains($customerStatus, [302, 403], 'Khách hàng không được xem nhật ký (302 hoặc 403)');

        $admin = $this->makeUser(['role' => 'admin', 'totp_enabled' => true]);
        $this->signIn($admin)->get(route('admin.logs'))->assertOk();
    }

    public function test_security_channel_is_configured_for_file_logging(): void
    {
        $channel = config('logging.channels.security');
        $this->assertIsArray($channel);
        $this->assertContains($channel['driver'], ['single', 'daily']);
    }

    public function test_user_identifier_not_stored_in_security_user_agent_or_ip_fields(): void
    {
        $user = $this->makeUser(['email' => 'lo.lo@example.com']);
        $this->post(route('auth.login.store'), ['identifier' => $user->email, 'password' => 'sai'])->assertRedirect();

        $this->assertSame(0, SecurityEvent::query()->where('user_agent', 'like', '%lo.lo@example.com%')->count());
        $this->assertSame(0, SecurityEvent::query()->where('ip', 'like', '%lo.lo@%')->count());
    }

    public function test_user_model_is_referenced_for_event_attribution(): void
    {
        $user = $this->makeUser();
        SecurityLog::event('login_failed', 'gắn người dùng', $user->id);

        $this->assertSame($user->id, SecurityEvent::query()->latest('id')->value('user_id'));
        $this->assertInstanceOf(User::class, $user);
    }
}
