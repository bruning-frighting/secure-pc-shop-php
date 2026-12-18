<?php

namespace App\Providers;

use App\Models\Category;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        // A06 chống "giữ hàng": đặt đơn bị giới hạn theo phút VÀ theo giờ (mỗi IP / mỗi tài khoản).
        RateLimiter::for('checkout', function (Request $request): array {
            $who = $request->user()?->getAuthIdentifier() ?? 'ip:'.$request->ip();

            return [
                Limit::perMinute(5)->by('checkout-m|'.$who),
                Limit::perHour(20)->by('checkout-h|'.$who),
            ];
        });

        // A07: mọi thao tác bắt nhập lại mật khẩu (đổi SĐT, đổi mật khẩu, bật/tắt 2FA, thêm/gỡ passkey) dùng CHUNG
        // một bộ đếm theo tài khoản, để kẻ cướp được phiên không cộng dồn hạn mức của nhiều route để đoán mật khẩu.
        RateLimiter::for('reauth', function (Request $request): array {
            $who = $request->user()?->getAuthIdentifier() ?? 'ip:'.$request->ip();

            return [
                Limit::perMinute(10)->by('reauth-m|'.$who),
                Limit::perHour(30)->by('reauth-h|'.$who),
            ];
        });

        // Dữ liệu chung cho layout (tương đương context_processor bản Flask).
        View::composer('layouts.base', function ($view): void {
            $isAdminArea = Route::is('admin.*');
            $cart = session('cart', []);

            $view->with([
                'shop' => config('shop') + ['free_ship' => (int) config('payments.shipping.free_from')],
                'navCategories' => $isAdminArea
                    ? collect()
                    : Category::query()->where('is_active', true)->orderBy('sort_order')->orderBy('id')->get(),
                'cartCount' => is_array($cart) ? array_sum(array_map('intval', $cart)) : 0,
            ]);
        });
    }
}
