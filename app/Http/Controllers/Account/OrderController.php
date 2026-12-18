<?php

namespace App\Http\Controllers\Account;

use App\Http\Controllers\Controller;
use App\Models\Order;
use Illuminate\Http\Request;

final class OrderController extends Controller
{
    public function index(Request $request)
    {
        $orders = Order::query()
            ->where('user_id', $request->user()->id)
            ->with('items')
            ->latest('created_at')
            ->get();

        return view('account.orders', ['orders' => $orders]);
    }

    /** IDOR: chỉ trả về đơn thuộc về người đang đăng nhập, còn lại 404. */
    public function show(Request $request, string $code)
    {
        $order = Order::query()
            ->where('user_id', $request->user()->id)
            ->where('order_code', $code)
            ->with('items')
            ->firstOrFail();

        return view('account.order_detail', ['order' => $order]);
    }
}
