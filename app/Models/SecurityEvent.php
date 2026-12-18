<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Nhật ký bảo mật. Dữ liệu đã được làm sạch bởi App\Services\SecurityLog. */
class SecurityEvent extends Model
{
    protected $table = 'security_events';

    public $timestamps = false;

    protected $fillable = [
        'user_id',
        'event',
        'ip',
        'user_agent',
        'detail',
        'created_at',
    ];

    protected function casts(): array
    {
        return [
            'created_at' => 'datetime',
        ];
    }
}
