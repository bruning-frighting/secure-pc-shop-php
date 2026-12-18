<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\Cache;
use PragmaRX\Google2FA\Google2FA;

/**
 * TOTP (RFC 6238) cho đăng nhập 2 lớp. Chống replay: mỗi mã chỉ dùng được một lần
 * (totp_last_counter tăng đơn điệu, cập nhật nguyên tử). Đếm sai và khóa theo TÀI KHOẢN (cache),
 * không theo phiên. verify() không tự ghi nhận lỗi: người gọi gọi recordFailure()/clearFailures().
 */
final class Totp
{
    private const WINDOW = 1;

    public static function newSecret(): string
    {
        return (new Google2FA)->generateSecretKey();
    }

    public static function verify(User $user, string $code): bool
    {
        $code = trim($code);
        if (! preg_match('/^\d{6}$/', $code)) {
            return false;
        }

        $secret = FieldCrypto::decrypt($user->totp_secret_enc);
        if ($secret === null || $secret === '') {
            return false;
        }

        $last = $user->totp_last_counter;
        $counter = (new Google2FA)->verifyKeyNewer($secret, $code, $last ?? 0, self::WINDOW);
        if (! is_int($counter)) {
            return false;
        }

        // Ghi nguyên tử: chỉ thắng khi counter mới lớn hơn counter đã dùng (chặn dùng lại mã đồng thời).
        $updated = User::query()
            ->whereKey($user->getKey())
            ->where(fn ($q) => $q->whereNull('totp_last_counter')->orWhere('totp_last_counter', '<', $counter))
            ->update(['totp_last_counter' => $counter]);

        if ($updated === 1) {
            $user->totp_last_counter = $counter;

            return true;
        }

        return false;
    }

    public static function isLocked(User $user): bool
    {
        return Cache::has(self::lockKey($user));
    }

    public static function recordFailure(User $user): void
    {
        $window = now()->addMinutes((int) config('security.mfa_failure_window_minutes'));
        Cache::add(self::failKey($user), 0, $window);
        $count = Cache::increment(self::failKey($user));

        if ($count >= (int) config('security.mfa_max_failures')) {
            Cache::put(self::lockKey($user), true, now()->addMinutes((int) config('security.lockout_minutes')));
            Cache::forget(self::failKey($user));
        }
    }

    public static function clearFailures(User $user): void
    {
        Cache::forget(self::failKey($user));
        Cache::forget(self::lockKey($user));
    }

    private static function failKey(User $user): string
    {
        return 'totp:fail:'.$user->getKey();
    }

    private static function lockKey(User $user): string
    {
        return 'totp:lock:'.$user->getKey();
    }
}
