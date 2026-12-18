<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// A06: hủy đơn trả trước quá hạn chưa thanh toán, hoàn tồn kho. Khi chạy bằng Docker, service `scheduler`
// trong docker-compose.yml gọi trực tiếp lệnh này (php.ini production tắt proc_open nên không dùng schedule:work).
Schedule::command('orders:expire-unpaid')->everyFiveMinutes()->withoutOverlapping();
