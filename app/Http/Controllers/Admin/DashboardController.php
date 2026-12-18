<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Models\Product;
use App\Models\SecurityEvent;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

final class DashboardController extends Controller
{
    private const DAYS = 30;

    public function index(): View
    {
        $lowStock = Product::query()
            ->where('is_active', true)
            ->where('stock', '<=', 5)
            ->orderBy('stock')
            ->limit(8)
            ->get();

        return view('admin.dashboard', [
            'summary' => $this->salesSummary(self::DAYS),
            'recent' => Order::query()->with('items')->orderByDesc('created_at')->limit(8)->get(),
            'lowStock' => $lowStock,
            'topProducts' => DB::table('order_items as oi')
                ->join('orders as o', 'o.id', '=', 'oi.order_id')
                ->where('o.status', '!=', 'cancelled')
                ->groupBy('oi.product_name')
                ->selectRaw('oi.product_name, SUM(oi.quantity) AS qty')
                ->orderByDesc('qty')
                ->limit(5)
                ->get(),
            'stats' => [
                'customers' => User::query()->where('role', 'customer')->count(),
                'products' => Product::query()->count(),
                'low_stock' => Product::query()->where('is_active', true)->where('stock', '<=', 5)->count(),
                'failed_logins' => SecurityEvent::query()
                    ->where('event', 'login_failed')
                    ->where('created_at', '>=', now()->subDay())
                    ->count(),
            ],
            'days' => self::DAYS,
        ]);
    }

    /** @return array{orders:int, revenue:int, waiting:int, cancelled:int, guest_orders:int} */
    private function salesSummary(int $days): array
    {
        if (DB::connection()->getDriverName() === 'sqlsrv') {
            // Bản SQL Server dùng stored procedure có sẵn (tham số hóa).
            $row = (array) DB::selectOne('EXEC dbo.usp_sales_summary @days = ?', [$days]);

            return [
                'orders' => (int) ($row['orders'] ?? 0),
                'revenue' => (int) ($row['revenue'] ?? 0),
                'waiting' => (int) ($row['waiting'] ?? 0),
                'cancelled' => (int) ($row['cancelled'] ?? 0),
                'guest_orders' => (int) ($row['guest'] ?? 0),
            ];
        }

        $since = now()->subDays($days);
        $base = fn () => Order::query()->where('created_at', '>=', $since);

        return [
            'orders' => $base()->count(),
            'revenue' => (int) $base()->where('payment_status', 'paid')->sum('total'),
            'waiting' => $base()->whereIn('status', ['pending', 'awaiting_payment'])->count(),
            'cancelled' => $base()->where('status', 'cancelled')->count(),
            'guest_orders' => $base()->whereNull('user_id')->count(),
        ];
    }
}
