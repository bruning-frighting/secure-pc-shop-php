<?php

declare(strict_types=1);

use Carbon\Carbon;

if (! function_exists('money')) {
    /** Hiển thị tiền VND kiểu Việt Nam: 1234567 -> "1.234.567₫" (như bộ lọc vnd bản Flask). */
    function money(int|float|string|null $value): string
    {
        return number_format((int) ($value ?? 0), 0, ',', '.').'₫';
    }
}

if (! function_exists('vn_datetime')) {
    /** CSDL lưu UTC; hiển thị theo giờ Việt Nam (UTC+7), như bộ lọc dt bản Flask. */
    function vn_datetime(?DateTimeInterface $value, string $format = 'H:i d/m/Y'): string
    {
        return $value === null ? '' : Carbon::instance($value)->timezone('Asia/Ho_Chi_Minh')->format($format);
    }
}
