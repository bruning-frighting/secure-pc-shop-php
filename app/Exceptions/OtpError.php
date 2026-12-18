<?php

declare(strict_types=1);

namespace App\Exceptions;

use RuntimeException;

/** Lỗi nghiệp vụ OTP (chờ gửi lại, không gửi được). Thông điệp dùng được trực tiếp cho người dùng. */
final class OtpError extends RuntimeException
{
}
