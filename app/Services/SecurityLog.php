<?php

declare(strict_types=1);

namespace App\Services;

use App\Exceptions\DeliveryError;
use App\Models\SecurityEvent;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

/** Nhật ký bảo mật: DB security_events + kênh log 'security', có cảnh báo admin (F12). */
final class SecurityLog
{
    /** Sự kiện gửi cảnh báo ngay cho admin, tối đa 1 mail/loại/15 phút. */
    private const ALERT_EVENTS = [
        'payment_bad_signature', 'payment_amount_mismatch', 'field_tamper', 'account_locked',
        'payment_duplicate', 'password_reset_locked', 'payment_after_cancel',
    ];

    public static function event(string $event, ?string $detail = null, ?int $userId = null): void
    {
        $event = self::clean($event, 50);
        $detail = self::clean($detail ?? '', 500);
        $ip = self::clean((string) (request()->ip() ?? '?'), 45);
        $userAgent = self::clean((string) request()->userAgent(), 255);

        SecurityEvent::query()->create([
            'user_id' => $userId,
            'event' => $event,
            'ip' => $ip,
            'user_agent' => $userAgent,
            'detail' => $detail,
            'created_at' => now(),
        ]);
        Log::channel('security')->info("SECURITY {$event} user=".($userId ?? 'null')." ip={$ip} {$detail}");

        if (in_array($event, self::ALERT_EVENTS, true)) {
            self::alert($event, $detail, $ip);
        }
        if ($event === 'login_failed') {
            self::checkLoginFlood($ip);
        }
    }

    /** Che định danh trước khi ghi log: a***@domain hoặc 012****789. */
    public static function mask(string $ident): string
    {
        if (str_contains($ident, '@')) {
            [$local, $domain] = explode('@', $ident, 2);

            return (mb_strlen($local) > 2 ? mb_substr($local, 0, 2) : mb_substr($local, 0, 1)).'***@'.$domain;
        }

        return strlen($ident) >= 7 ? substr($ident, 0, 3).'****'.substr($ident, -3) : '****';
    }

    /** Loại ký tự điều khiển (\r \n …) để chống log forging (N2), rồi cắt theo độ dài. */
    private static function clean(string $value, int $max): string
    {
        $value = mb_scrub($value, 'UTF-8');
        $value = preg_replace('/[\x00-\x1F\x7F]/', '', $value) ?? '';

        return mb_substr($value, 0, $max);
    }

    private static function alert(string $event, string $detail, string $ip): void
    {
        $to = (string) config('security.alert_email');
        if ($to === '') {
            return;
        }
        $key = 'security-alert:'.$event;
        if (! Cache::add($key, 1, (int) config('security.alert_cooldown_seconds'))) {
            return;
        }

        try {
            Notify::sendEmail(
                $to,
                "[SecurePC] Cảnh báo bảo mật: {$event}",
                "Sự kiện: {$event}\nIP: {$ip}\nChi tiết: {$detail}\nThời điểm: ".now()->toDateTimeString(),
            );
        } catch (DeliveryError) {
            Log::channel('security')->error("Không gửi được cảnh báo bảo mật: {$event}");
        }
    }

    private static function checkLoginFlood(string $ip): void
    {
        $minutes = (int) config('security.alert_login_flood_window_minutes');
        $count = SecurityEvent::query()->where('event', 'login_failed')
            ->where('created_at', '>=', now()->subMinutes($minutes))->count();
        if ($count >= (int) config('security.alert_login_flood_threshold')) {
            self::alert('login_flood', "{$count} lần đăng nhập sai trong {$minutes} phút", $ip);
        }
    }
}
