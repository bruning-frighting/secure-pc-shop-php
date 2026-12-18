<?php

use App\Http\Controllers\Account\OrderController;
use App\Http\Controllers\Account\ProfileController;
use App\Http\Controllers\Account\SecurityController;
use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\Auth\PasswordResetController;
use App\Http\Controllers\Auth\RegisterController;
use App\Http\Controllers\Auth\TwoFactorController;
use App\Http\Controllers\PasskeyController;
use Illuminate\Support\Facades\Route;

// Đăng ký và xác minh email
Route::get('/dang-ky', [RegisterController::class, 'show'])->name('auth.register');
Route::post('/dang-ky', [RegisterController::class, 'store'])->middleware('throttle:5,60')->name('auth.register.store');
Route::get('/xac-minh-email', [RegisterController::class, 'verifyForm'])->name('auth.verify_email');
Route::post('/xac-minh-email', [RegisterController::class, 'verify'])->middleware('throttle:10,1')->name('auth.verify_email.store');
Route::post('/xac-minh-email/gui-lai', [RegisterController::class, 'resend'])->middleware('throttle:5,60')->name('auth.verify_email.resend');

// Đăng nhập và đăng xuất
Route::get('/dang-nhap', [LoginController::class, 'show'])->name('auth.login');
Route::post('/dang-nhap', [LoginController::class, 'login'])->middleware('throttle:10,1')->name('auth.login.store');
Route::post('/dang-xuat', [LoginController::class, 'logout'])->name('auth.logout');

// Xác thực hai lớp khi đăng nhập
Route::get('/dang-nhap/xac-thuc', [TwoFactorController::class, 'show'])->name('auth.login_2fa');
Route::post('/dang-nhap/xac-thuc', [TwoFactorController::class, 'verify'])->middleware('throttle:10,1')->name('auth.login_2fa.store');
Route::post('/dang-nhap/xac-thuc/gui-ma', [TwoFactorController::class, 'send'])->middleware('throttle:5,10')->name('auth.login_2fa.send');
Route::post('/dang-nhap/khoa-bao-mat/bat-dau', [PasskeyController::class, 'authBegin'])->middleware('throttle:10,1')->name('auth.passkey_login_begin');
Route::post('/dang-nhap/khoa-bao-mat/xac-thuc', [PasskeyController::class, 'authFinish'])->middleware('throttle:10,1')->name('auth.passkey_login_finish');

// Quên và đặt lại mật khẩu
Route::get('/quen-mat-khau', [PasswordResetController::class, 'showForgot'])->name('auth.forgot_password');
Route::post('/quen-mat-khau', [PasswordResetController::class, 'forgot'])->middleware('throttle:5,60')->name('auth.forgot.store');
Route::get('/dat-lai-mat-khau', [PasswordResetController::class, 'showReset'])->name('auth.reset_password');
Route::post('/dat-lai-mat-khau', [PasswordResetController::class, 'reset'])->middleware('throttle:10,60')->name('auth.reset_password.store');

// Tài khoản (yêu cầu đăng nhập)
Route::middleware('auth.shop')->group(function () {
    Route::get('/tai-khoan', [ProfileController::class, 'show'])->name('account.profile');
    Route::post('/tai-khoan', [ProfileController::class, 'update'])->middleware('throttle:reauth')->name('account.profile.store');
    Route::get('/tai-khoan/xac-minh-sdt', [ProfileController::class, 'verifyPhoneForm'])->name('account.verify_phone');
    Route::post('/tai-khoan/xac-minh-sdt/gui-ma', [ProfileController::class, 'sendPhoneCode'])->middleware('throttle:10,1')->name('account.verify_phone.send');
    Route::post('/tai-khoan/xac-minh-sdt', [ProfileController::class, 'verifyPhone'])->middleware('throttle:10,1')->name('account.verify_phone.store');

    Route::get('/tai-khoan/bao-mat', [SecurityController::class, 'show'])->name('account.security');
    Route::get('/tai-khoan/doi-mat-khau', [SecurityController::class, 'changePasswordForm'])->name('account.change_password');
    Route::post('/tai-khoan/doi-mat-khau', [SecurityController::class, 'changePassword'])->middleware(['throttle:5,1', 'throttle:reauth'])->name('account.change_password.store');
    Route::post('/tai-khoan/dang-xuat-tat-ca', [SecurityController::class, 'logoutAll'])->middleware('throttle:5,1')->name('account.logout_all');

    Route::get('/tai-khoan/bao-mat/ung-dung', [SecurityController::class, 'totpSetup'])->name('account.totp_setup');
    Route::post('/tai-khoan/bao-mat/ung-dung', [SecurityController::class, 'totpConfirm'])->middleware(['throttle:10,1', 'throttle:reauth'])->name('account.totp_setup.store');
    Route::post('/tai-khoan/bao-mat/ung-dung/tat', [SecurityController::class, 'totpDisable'])->middleware(['throttle:5,1', 'throttle:reauth'])->name('account.totp_disable');

    Route::get('/tai-khoan/bao-mat/{channel}/bat', [SecurityController::class, 'mfaChannelForm'])->whereIn('channel', ['email', 'sms'])->name('account.mfa_channel');
    Route::post('/tai-khoan/bao-mat/{channel}/bat/gui-ma', [SecurityController::class, 'mfaChannelSend'])->whereIn('channel', ['email', 'sms'])->middleware('throttle:10,1')->name('account.mfa_channel.send');
    Route::post('/tai-khoan/bao-mat/{channel}/bat/xac-nhan', [SecurityController::class, 'mfaChannelConfirm'])->whereIn('channel', ['email', 'sms'])->middleware('throttle:10,1')->name('account.mfa_channel.confirm');
    Route::post('/tai-khoan/bao-mat/{channel}/tat', [SecurityController::class, 'mfaChannelDisable'])->whereIn('channel', ['email', 'sms'])->middleware(['throttle:5,1', 'throttle:reauth'])->name('account.mfa_channel.disable');
    Route::post('/tai-khoan/bao-mat/khoa/{cid}/go', [SecurityController::class, 'passkeyRemove'])->whereNumber('cid')->middleware(['throttle:5,1', 'throttle:reauth'])->name('account.passkey.remove');

    Route::get('/tai-khoan/don-hang', [OrderController::class, 'index'])->name('account.orders');
    Route::get('/tai-khoan/don-hang/{code}', [OrderController::class, 'show'])->where('code', '[A-Za-z0-9\-_]+')->name('account.order_detail');

    Route::post('/khoa-bao-mat/dang-ky/bat-dau', [PasskeyController::class, 'registerBegin'])->middleware(['throttle:10,1', 'throttle:reauth'])->name('passkey.register_begin');
    Route::post('/khoa-bao-mat/dang-ky/hoan-tat', [PasskeyController::class, 'registerFinish'])->middleware('throttle:10,1')->name('passkey.register_finish');
});
