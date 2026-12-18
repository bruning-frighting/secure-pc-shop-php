<?php

declare(strict_types=1);

namespace App\Services;

/** Băm mật khẩu Argon2id (m=65536, t=3, p=2), tương thích hash do bản Flask (argon2-cffi) tạo. */
final class Passwords
{
    private const OPTIONS = ['memory_cost' => 65536, 'time_cost' => 3, 'threads' => 2];

    /**
     * Hash Argon2id cố định (cùng tham số) của một chuỗi ngẫu nhiên không ai biết, dùng cho dummyVerify.
     * Phải là hằng số: dưới PHP-FPM biến static bị xóa sau mỗi request, nên nếu sinh hash lúc chạy thì nhánh
     * "tài khoản không tồn tại" tốn 2 lần Argon2id (hash + verify) so với 1 lần ở nhánh "sai mật khẩu" -> lộ tài khoản.
     */
    private const DUMMY_HASH = '$argon2id$v=19$m=65536,t=3,p=2$d0xJZW5vbGVxc0ZIYlJzcA$KBfUgkqbyct7y2pteo31NQrI+cLqW4ygD9M1/uZ/sVc';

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

    /** Tốn đúng một lần Argon2id như khi kiểm mật khẩu thật, để mọi nhánh thất bại có cùng thời gian phản hồi. */
    public static function dummyVerify(): void
    {
        password_verify(bin2hex(random_bytes(8)), self::DUMMY_HASH);
    }
}
