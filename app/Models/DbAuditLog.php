<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Chỉ đọc: bảng do trigger ghi; tài khoản ứng dụng bị DENY INSERT/UPDATE/DELETE. */
class DbAuditLog extends Model
{
    protected $table = 'db_audit_log';

    public $timestamps = false;

    protected $fillable = [];

    protected function casts(): array
    {
        return [
            'record_id' => 'integer',
            'changed_at' => 'datetime',
        ];
    }
}
