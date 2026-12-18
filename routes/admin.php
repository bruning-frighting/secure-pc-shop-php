<?php

use App\Http\Controllers\Admin\CategoryController;
use App\Http\Controllers\Admin\DashboardController;
use App\Http\Controllers\Admin\LogController;
use App\Http\Controllers\Admin\OrderController;
use App\Http\Controllers\Admin\ProductController;
use App\Http\Controllers\Admin\UserController;
use Illuminate\Support\Facades\Route;

// 'admin' (RequireRole) đã gọi RequireAdmin2fa cho quản trị viên.
Route::middleware(['auth.shop', 'admin'])->prefix('/quan-tri')->name('admin.')->group(function (): void {
    Route::get('/', [DashboardController::class, 'index'])->name('dashboard');

    Route::get('/san-pham', [ProductController::class, 'index'])->name('products');
    Route::get('/san-pham/moi', [ProductController::class, 'create'])->name('product_new');
    Route::post('/san-pham/moi', [ProductController::class, 'store'])->name('product_store');
    Route::get('/san-pham/{pid}', [ProductController::class, 'edit'])->whereNumber('pid')->name('product_edit');
    Route::post('/san-pham/{pid}', [ProductController::class, 'update'])->whereNumber('pid')->name('product_update');
    Route::post('/san-pham/{pid}/an-hien', [ProductController::class, 'toggle'])->whereNumber('pid')->name('product_toggle');
    Route::post('/san-pham/{pid}/anh/{iid}/{action}', [ProductController::class, 'image'])
        ->whereNumber(['pid', 'iid'])
        ->whereIn('action', ['xoa', 'dai-dien'])
        ->name('product_image');

    Route::get('/danh-muc', [CategoryController::class, 'index'])->name('categories');
    Route::post('/danh-muc', [CategoryController::class, 'store'])->name('category_store');
    Route::get('/danh-muc/{cid}', [CategoryController::class, 'edit'])->whereNumber('cid')->name('category_edit');
    Route::post('/danh-muc/{cid}', [CategoryController::class, 'update'])->whereNumber('cid')->name('category_update');

    Route::get('/don-hang', [OrderController::class, 'index'])->name('orders');
    Route::get('/don-hang/{code}', [OrderController::class, 'show'])->where('code', '[A-Za-z0-9\-_]{1,20}')->name('order_detail');
    Route::post('/don-hang/{code}', [OrderController::class, 'update'])->where('code', '[A-Za-z0-9\-_]{1,20}')->name('order_update');
    Route::post('/don-hang/{code}/xac-nhan-chuyen-khoan', [OrderController::class, 'confirmBank'])
        ->where('code', '[A-Za-z0-9\-_]{1,20}')
        ->name('order_confirm_bank');

    Route::get('/khach-hang', [UserController::class, 'index'])->name('users');
    Route::post('/khach-hang/{uid}/khoa', [UserController::class, 'toggle'])->whereNumber('uid')->name('user_toggle');

    Route::get('/nhat-ky', [LogController::class, 'index'])->name('logs');
});
