<?php

declare(strict_types=1);

namespace App\Services;

/** Băm mật khẩu Argon2id (m=65536, t=3, p=2), tương thích hash do bản Flask (argon2-cffi) tạo. */
final class Passwords
{
    private const OPTIONS = ['memory_cost' => 65536, 'time_cost' => 3, 'threads' => 2];

    private static ?string $dummyHash = null;

    public static function hash(string $pw): string
    {
        return password_hash($pw, PASSWORD_ARGON2ID, self::OPTIONS);
    }

    /** Khi hash null (tài khoản không tồn tại) vẫn chạy một lần verify để thời gian phản hồi như nhau. */
    public static function verify(string $pw, ?string $hash): bool
    {
        if ($hash === null || $hash === '') {
            self::dummyVerify();

            return false;
        }

        return password_verify($pw, $hash);
    }

    public static function needsRehash(string $hash): bool
    {
        return password_needs_rehash($hash, PASSWORD_ARGON2ID, self::OPTIONS);
    }

    public static function dummyVerify(): void
    {
        self::$dummyHash ??= password_hash(bin2hex(random_bytes(16)), PASSWORD_ARGON2ID, self::OPTIONS);
        password_verify(bin2hex(random_bytes(8)), self::$dummyHash);
    }
}
