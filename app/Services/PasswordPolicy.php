<?php

declare(strict_types=1);

namespace App\Services;

/** Chính sách mật khẩu mạnh, giống security.password_problems của bản Flask (tối thiểu 10 ký tự). */
final class PasswordPolicy
{
    private const COMMON = [
        '123456789', '1234567890', 'password', 'password123', 'matkhau123', 'qwerty123',
        'abc123456', 'iloveyou', 'admin123', 'admin@123', '12345678910', '11111111',
        'Aa@123456', 'Password@123', 'P@ssw0rd', 'P@ssword123', 'Abc@12345',
    ];

    /** @return list<string> danh sách lỗi (rỗng nghĩa là đạt) */
    public static function problems(string $pw, string $email = ''): array
    {
        $problems = [];
        $len = mb_strlen($pw);
        if ($len < 10) {
            $problems[] = 'Mật khẩu phải có ít nhất 10 ký tự.';
        }
        if ($len > 128) {
            $problems[] = 'Mật khẩu tối đa 128 ký tự.';
        }
        if (! preg_match('/[a-z]/', $pw)) {
            $problems[] = 'Cần ít nhất 1 chữ thường.';
        }
        if (! preg_match('/[A-Z]/', $pw)) {
            $problems[] = 'Cần ít nhất 1 chữ HOA.';
        }
        if (! preg_match('/\d/', $pw)) {
            $problems[] = 'Cần ít nhất 1 chữ số.';
        }
        if (! preg_match('/[^A-Za-z0-9]/', $pw)) {
            $problems[] = 'Cần ít nhất 1 ký tự đặc biệt.';
        }
        $lower = mb_strtolower($pw);
        if (in_array($pw, self::COMMON, true) || in_array($lower, self::COMMON, true)) {
            $problems[] = 'Mật khẩu quá phổ biến, dễ bị đoán.';
        }
        $local = $email !== '' ? mb_strtolower(explode('@', $email, 2)[0]) : '';
        if ($local !== '' && mb_strlen($local) >= 4 && str_contains($lower, $local)) {
            $problems[] = 'Mật khẩu không được chứa tên email.';
        }

        return $problems;
    }
}
