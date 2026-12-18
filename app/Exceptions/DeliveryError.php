<?php

declare(strict_types=1);

namespace App\Exceptions;

use RuntimeException;

/** Gửi email/SMS thất bại. Thông điệp hiển thị cho người dùng KHÔNG chứa chi tiết nhà cung cấp. */
final class DeliveryError extends RuntimeException
{
}
