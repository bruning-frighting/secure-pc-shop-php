<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Mã OTP: chỉ lưu HMAC của mã và của đích nhận (không lưu bản rõ). */
class OtpCode extends Model
{
    protected $table = 'otp_codes';

    public $timestamps = false;

    protected $fillable = [
        'user_id',
        'purpose',
        'channel',
        'target_hash',
        'ref',
        'code_hash',
        'attempts',
        'expires_at',
        'consumed_at',
        'created_at',
    ];

    protected function casts(): array
    {
        return [
            'user_id' => 'integer',
            'attempts' => 'integer',
            'expires_at' => 'datetime',
            'consumed_at' => 'datetime',
            'created_at' => 'datetime',
        ];
    }
}
