<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Services\OrderService;
use Illuminate\Console\Command;

/**
 * A06: hủy đơn trả trước (VNPay/MoMo/chuyển khoản) quá hạn chưa thanh toán và hoàn tồn kho.
 * Chặn kiểu tấn công "giữ hàng": đặt hàng loạt đơn không trả tiền để sản phẩm hiện hết hàng.
 * Chạy định kỳ bởi service `scheduler` trong docker-compose.yml (vòng lặp sh, không cần proc_open).
 */
final class ExpireUnpaidOrders extends Command
{
    protected $signature = 'orders:expire-unpaid';

    protected $description = 'Hủy đơn trả trước quá hạn chưa thanh toán và hoàn tồn kho';

    public function handle(): int
    {
        $count = OrderService::expireUnpaid();
        $this->info("Đã hủy {$count} đơn quá hạn thanh toán.");

        return self::SUCCESS;
    }
}
