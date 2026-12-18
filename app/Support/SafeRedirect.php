<?php

declare(strict_types=1);

namespace App\Support;

final class SafeRedirect
{
    /** Chỉ chấp nhận đường dẫn tương đối cùng origin (chống open redirect), như is_safe_redirect bản Flask. */
    public static function ok(?string $url): bool
    {
        if ($url === null || $url === '') {
            return false;
        }
        $url = trim($url);
        if (! str_starts_with($url, '/') || str_starts_with($url, '//') || str_starts_with($url, '/\\')) {
            return false;
        }
        if (str_contains($url, '\\')) {
            return false;
        }
        $parts = parse_url($url);

        return $parts !== false && ! isset($parts['scheme']) && ! isset($parts['host']);
    }
}
