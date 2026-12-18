<?php

declare(strict_types=1);

namespace App\Support;

final class Like
{
    /**
     * Escape ký tự đặc biệt của LIKE dùng với ESCAPE '\' (SQL Server): \, %, _ và [ (mở lớp ký tự).
     * Dùng: ->where(..., 'like', '%'.Like::escape($q).'%') kèm ESCAPE '\'.
     */
    public static function escape(string $value): string
    {
        return str_replace(['\\', '%', '_', '['], ['\\\\', '\\%', '\\_', '\\['], $value);
    }
}
