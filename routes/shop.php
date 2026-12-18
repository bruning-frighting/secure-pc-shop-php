<?php

declare(strict_types=1);

use App\Http\Controllers\CartController;
use App\Http\Controllers\CheckoutController;
use App\Http\Controllers\MockpayController;
use App\Http\Controllers\ShopController;
use Illuminate\Support\Facades\Route;

// ---------------------------------------------------------------- Cửa hàng
Route::get('/', [ShopController::class, 'home'])->name('shop.home');
Route::get('/danh-muc/{slug}', [ShopController::class, 'category'])->name('shop.category');
Route::get('/tim-kiem', [ShopController::class, 'search'])->middleware('throttle:60,1')->name('shop.search');
Route::get('/san-pham/{slug}', [ShopController::class, 'product'])->name('shop.product');
Route::post('/san-pham/{slug}/danh-gia', [ShopController::class, 'addReview'])
    ->middleware(['auth.shop', 'throttle:5,1'])
    ->name('shop.review');
Route::get('/chinh-sach-bao-mat', [ShopController::class, 'privacy'])->name('shop.privacy');
Route::get('/dieu-khoan-su-dung', [ShopController::class, 'terms'])->name('shop.terms');
Route::get('/chinh-sach-doi-tra', [ShopController::class, 'returns'])->name('shop.returns');
Route::get('/nguon-hinh-anh', [ShopController::class, 'credits'])->name('shop.credits');

// ---------------------------------------------------------------- Giỏ hàng
Route::prefix('/gio-hang')->name('cart.')->group(function (): void {
    Route::get('/', [CartController::class, 'view'])->name('view');
    Route::post('/them', [CartController::class, 'add'])->name('add');
    Route::post('/cap-nhat', [CartController::class, 'update'])->name('update');
    Route::post('/xoa/{pid}', [CartController::class, 'remove'])->whereNumber('pid')->name('remove');
});

// ---------------------------------------------------------------- Đặt hàng & thanh toán
Route::get('/thanh-toan', [CheckoutController::class, 'show'])->name('checkout.checkout');
Route::post('/thanh-toan', [CheckoutController::class, 'place'])->middleware('throttle:checkout');
Route::get('/don-hang/{code}/hoan-tat', [CheckoutController::class, 'done'])->name('checkout.done');
Route::get('/don-hang/{code}/thanh-toan', [CheckoutController::class, 'pay'])
    ->middleware('throttle:20,1')
    ->name('checkout.pay');
Route::post('/don-hang/{code}/huy', [CheckoutController::class, 'cancel'])->name('checkout.cancel');

Route::get('/tra-cuu-don-hang', [CheckoutController::class, 'lookupForm'])->name('checkout.lookup');
Route::post('/tra-cuu-don-hang', [CheckoutController::class, 'lookup'])->middleware('throttle:10,60');
Route::get('/tra-cuu-don-hang/xac-thuc', [CheckoutController::class, 'lookupVerifyForm'])->name('checkout.lookup_verify');
Route::post('/tra-cuu-don-hang/xac-thuc', [CheckoutController::class, 'lookupVerify'])->middleware('throttle:10,1');

Route::get('/thanh-toan/vnpay/tra-ve', [CheckoutController::class, 'vnpayReturn'])->name('checkout.vnpay_return');
Route::get('/thanh-toan/vnpay/ipn', [CheckoutController::class, 'vnpayIpn'])
    ->middleware('throttle:60,1')
    ->name('checkout.vnpay_ipn');
Route::get('/thanh-toan/momo/tra-ve', [CheckoutController::class, 'momoReturn'])->name('checkout.momo_return');
Route::post('/thanh-toan/momo/ipn', [CheckoutController::class, 'momoIpn'])
    ->middleware('throttle:60,1')
    ->name('checkout.momo_ipn');

// ---------------------------------------------------------------- Cổng thanh toán thử nghiệm
Route::prefix('/cong-thanh-toan-thu-nghiem')->name('mockpay.')->group(function (): void {
    Route::get('/vnpay', [MockpayController::class, 'vnpay'])->name('vnpay');
    Route::post('/vnpay/ket-qua', [MockpayController::class, 'vnpayResult'])->name('vnpay_result');
    Route::get('/momo', [MockpayController::class, 'momo'])->name('momo');
    Route::post('/momo/ket-qua', [MockpayController::class, 'momoResult'])->name('momo_result');
});
