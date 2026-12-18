<?php

namespace Tests\Feature\Auth;

use App\Http\Middleware\SessionGuard;
use App\Models\User;
use App\Services\FieldCrypto;
use App\Services\Notify;
use App\Services\Passwords;

/** Helper dùng chung cho test xác thực: tạo người dùng đúng schema, đăng nhập giả lập và đọc mã OTP từ hộp thư test. */
trait CreatesAuthUsers
{
    public const PASSWORD = 'MatKhau!2025xyz';

    protected function makeUser(array $attrs = []): User
    {
        $phone = $attrs['phone'] ?? '09' . random_int(10000000, 99999999);
        unset($attrs['phone']);

        $user = new User();
        $user->forceFill(array_merge([
            'email' => 'user' . uniqid() . '@example.com',
            'full_name' => 'Nguyễn Văn A',
            'password_hash' => Passwords::hash(self::PASSWORD),
            'email_verified' => true,
            'phone_enc' => FieldCrypto::encrypt($phone),
            'phone_hash' => FieldCrypto::phoneHash($phone),
            'phone_verified' => false,
            'role' => 'customer',
            'is_active' => true,
            'failed_logins' => 0,
            'session_version' => 1,
            'totp_enabled' => false,
            'mfa_email' => false,
            'mfa_sms' => false,
            'password_changed_at' => now(),
        ], $attrs))->save();

        return $user;
    }

    /** Đăng nhập giả lập đúng như SessionGuard::start() sau khi xác thực thật. */
    protected function signIn(User $user): static
    {
        $this->actingAs($user)->withSession([
            SessionGuard::KEY_AUTH_AT => time(),
            SessionGuard::KEY_LAST_SEEN => time(),
            SessionGuard::KEY_AUTH_SV => (int) $user->session_version,
        ]);

        return $this;
    }

    /** Xóa hộp thư test (Notify::$outbox) trước khi gửi mail trong một test. */
    protected function useArrayMailer(): void
    {
        Notify::$outbox = [];
    }

    /** Mã 6 số trong email OTP gửi gần nhất của hộp thư test. */
    protected function lastOtpCode(): string
    {
        $last = end(Notify::$outbox);
        preg_match('/\b(\d{6})\b/', (string) ($last['text'] ?? ''), $m);

        return $m[1] ?? '';
    }
}
