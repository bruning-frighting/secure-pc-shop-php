<?php

namespace App\Providers;

use App\Models\Category;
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
