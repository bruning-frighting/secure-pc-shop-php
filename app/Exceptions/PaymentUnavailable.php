<?php

declare(strict_types=1);

namespace App\Exceptions;

use RuntimeException;

/** Cổng thanh toán timeout/lỗi kết nối: đơn KHÔNG đổi trạng thái (A10). */
final class PaymentUnavailable extends RuntimeException
{
}
