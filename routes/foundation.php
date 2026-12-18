<?php

use Illuminate\Support\Facades\Route;

// Chỉ môi trường kiểm thử: route ném lỗi để kiểm tra trang lỗi chung (không lộ stack trace).
if (app()->environment('testing')) {
    Route::get('/__kiem-tra/loi', fn () => throw new RuntimeException('Lỗi thử nghiệm'))
        ->name('foundation.test-error');
}
