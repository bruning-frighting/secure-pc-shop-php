<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\Product;
use App\Support\Cart;
use App\Support\SafeRedirect;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class CartController extends Controller
{
    public function view(Request $request): View|RedirectResponse
    {
        if ($blocked = Cart::adminRedirect($request)) {
            return $blocked;
        }

        $lines = Cart::lines(Cart::items());
        $subtotal = Cart::subtotal($lines);

        return view('cart.cart', [
            'lines' => $lines,
            'subtotal' => $subtotal,
            'shipping' => Cart::shippingFor($subtotal),
        ]);
    }

    public function add(Request $request): RedirectResponse
    {
        if ($blocked = Cart::adminRedirect($request)) {
            return $blocked;
        }

        $pid = Cart::requestPid($request, 'product_id');
        $product = $pid === null
            ? null
            : Product::query()->whereKey($pid)->where('is_active', true)->first();
        if ($product === null) {
            return redirect()->route('shop.home')->with('danger', 'Sản phẩm không tồn tại.');
        }

        $cart = Cart::items();
        if (! array_key_exists($product->id, $cart) && count($cart) >= Cart::MAX_LINES) {
            return redirect()->route('cart.view')->with('warning', 'Giỏ hàng đã đầy.');
        }

        if ($product->stock <= 0) {
            return redirect()->route('shop.product', ['slug' => $product->slug])
                ->with('warning', 'Sản phẩm tạm hết hàng.');
        }

        $qty = min(Cart::MAX_QTY, ($cart[$product->id] ?? 0) + Cart::parseQty($request->input('qty')));
        $warning = null;
        if ($qty > $product->stock) {
            $warning = 'Chỉ còn '.$product->stock.' sản phẩm trong kho.';
            $qty = $product->stock;
        }

        $cart[$product->id] = $qty;
        Cart::save($cart);

        if ($request->boolean('buy_now')) {
            $response = redirect()->route('checkout.checkout');
        } else {
            $back = $request->input('back');
            $target = is_string($back) && SafeRedirect::ok($back) ? $back : route('cart.view', [], false);
            $response = redirect($target)->with('success', 'Đã thêm “'.$product->name.'” vào giỏ hàng.');
        }

        return $warning === null ? $response : $response->with('warning', $warning);
    }

    public function update(Request $request): RedirectResponse
    {
        $cart = Cart::items();
        foreach (array_keys($cart) as $pid) {
            $raw = $request->input('qty_'.$pid);
            if ($raw !== null) {
                $cart[$pid] = Cart::parseQty($raw, $cart[$pid]);
            }
        }
        Cart::save($cart);

        return redirect()->route('cart.view')->with('info', 'Đã cập nhật giỏ hàng.');
    }

    public function remove(int $pid): RedirectResponse
    {
        $cart = Cart::items();
        unset($cart[$pid]);
        Cart::save($cart);

        return redirect()->route('cart.view');
    }
}
