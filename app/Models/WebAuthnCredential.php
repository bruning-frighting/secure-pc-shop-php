<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Passkey (WebAuthn): chỉ lưu khóa công khai. */
class WebAuthnCredential extends Model
{
    protected $table = 'webauthn_credentials';

    public $timestamps = false;

    protected $fillable = [
        'user_id',
        'credential_id',
        'public_key',
        'sign_count',
        'name',
        'is_active',
        'created_at',
        'last_used_at',
    ];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'sign_count' => 'integer',
            'created_at' => 'datetime',
            'last_used_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }
}
