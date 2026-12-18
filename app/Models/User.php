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

    /** @return list<string> */
    protected function mfaMethods(): Attribute
    {
        return Attribute::get(function (): array {
            $methods = [];
            if ($this->totp_enabled) {
                $methods[] = 'totp';
            }
            if ($this->mfa_email) {
                $methods[] = 'email';
            }
            if ($this->mfa_sms) {
                $methods[] = 'sms';
            }

            return $methods;
        });
    }

    protected function hasMfa(): Attribute
    {
        return Attribute::get(fn (): bool => $this->mfa_methods !== []);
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
