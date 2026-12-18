<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Database\Eloquent\Factories\HasFactory;

/**
 * Tài khoản. role, is_active, session_version, failed_logins, locked_until, totp_* và mfa_* KHÔNG nằm trong $fillable:
 * chỉ được đổi qua service có kiểm soát (chống mass assignment leo thang đặc quyền).
 *
 * @property-read bool $is_admin
 * @property-read list<string> $mfa_methods
 * @property-read bool $has_mfa
 * @property-read bool $has_strong_mfa
 */

class User extends Authenticatable
{
    use HasFactory;

    protected $table = 'users';

    public $timestamps = false;

    protected $fillable = [
        'email',
        'email_verified',
        'password_hash',
        'full_name',
        'phone_enc',
        'phone_hash',
        'phone_verified',
        'address_enc',
        'last_login_at',
        'password_changed_at',
    ];

    protected $hidden = [
        'password_hash',
        'phone_enc',
        'phone_hash',
        'address_enc',
        'totp_secret_enc',
        'remember_token',
    ];

    protected function casts(): array
    {
        return [
            'email_verified' => 'boolean',
            'phone_verified' => 'boolean',
            'is_active' => 'boolean',
            'totp_enabled' => 'boolean',
            'mfa_email' => 'boolean',
            'mfa_sms' => 'boolean',
            'failed_logins' => 'integer',
            'session_version' => 'integer',
            'totp_last_counter' => 'integer',
            'locked_until' => 'datetime',
            'last_login_at' => 'datetime',
            'password_changed_at' => 'datetime',
            'created_at' => 'datetime',
        ];
    }

    /** Laravel Auth đọc hash mật khẩu từ cột password_hash. */
    public function getAuthPasswordName(): string
    {
        return 'password_hash';
    }

    public function getAuthPassword(): string
    {
        return (string) $this->password_hash;
    }

    public function getRememberTokenName(): string
    {
        return '';
    }

    protected function isAdmin(): Attribute
    {
        return Attribute::get(fn (): bool => $this->role === 'admin');
    }

    /** Yếu tố xác thực không đi chung kênh với khôi phục mật khẩu. */
    public const STRONG_MFA = ['passkey', 'totp'];

    /** @return list<string> */
    protected function mfaMethods(): Attribute
    {
        return Attribute::get(function (): array {
            $methods = [];
            // Passkey là cách 2FA mạnh nhất (chống phishing) nên được đề xuất trước.
            $hasPasskey = $this->relationLoaded('passkeys')
                ? $this->passkeys->isNotEmpty()
                : ($this->exists && $this->passkeys()->exists());
            if ($hasPasskey) {
                $methods[] = 'passkey';
            }
            if ($this->totp_enabled) {
                $methods[] = 'totp';
            }
            if ($this->mfa_email) {
                $methods[] = 'email';
            }
            if ($this->mfa_sms) {
                $methods[] = 'sms';
            }

            // Quản trị viên đã có yếu tố MẠNH (passkey / ứng dụng xác thực) thì chỉ được dùng yếu tố mạnh: mã qua
            // email/SMS đi cùng kênh với "quên mật khẩu", ai chiếm được hộp thư/SIM là qua được cả hai bước.
            // Admin CHƯA có yếu tố mạnh vẫn phải qua mã email/SMS khi đăng nhập (không hạ xuống chỉ còn mật khẩu,
            // để người chỉ biết mật khẩu không tự gắn ứng dụng xác thực của họ), rồi bị RequireAdmin2fa bắt bật yếu tố mạnh.
            if ($this->role === 'admin') {
                $strong = array_values(array_intersect($methods, self::STRONG_MFA));
                if ($strong !== []) {
                    $methods = $strong;
                }
            }

            return $methods;
        });
    }

    protected function hasMfa(): Attribute
    {
        return Attribute::get(fn (): bool => $this->mfa_methods !== []);
    }

    /** Có passkey hoặc ứng dụng xác thực (điều kiện để quản trị viên vào khu quản trị). */
    protected function hasStrongMfa(): Attribute
    {
        return Attribute::get(fn (): bool => array_intersect($this->mfa_methods, self::STRONG_MFA) !== []);
    }

    public function passkeys(): HasMany
    {
        return $this->hasMany(WebAuthnCredential::class, 'user_id')->where('is_active', true);
    }

    public function orders(): HasMany
    {
        return $this->hasMany(Order::class, 'user_id');
    }

    public function reviews(): HasMany
    {
        return $this->hasMany(Review::class, 'user_id');
    }
}
