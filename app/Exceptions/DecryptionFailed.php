<?php

declare(strict_types=1);

namespace App\Exceptions;

use RuntimeException;

/** Ciphertext bị sửa hoặc sai khóa (N4): fail-closed, không bao giờ trả chuỗi thay thế. */
final class DecryptionFailed extends RuntimeException
{
    public function __construct(string $message = 'Không giải mã được dữ liệu.')
    {
        parent::__construct($message);
    }
}
