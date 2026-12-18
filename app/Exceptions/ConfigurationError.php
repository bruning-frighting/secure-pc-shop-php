<?php

declare(strict_types=1);

namespace App\Exceptions;

use RuntimeException;

/** Cấu hình bí mật/môi trường sai hoặc thiếu. */
final class ConfigurationError extends RuntimeException
{
}
