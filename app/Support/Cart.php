<?php

declare(strict_types=1);

namespace App\Support;

use App\Models\Product;
use Illuminate\Http\Request;
use Illuminate\Http\RedirectResponse;

/**
 * Giỏ hàng: session chỉ lưu [productId => qty]. Giá luôn đọc lại từ CSDL (A06 chống sửa giá).
 */
final class Cart
{
    public const MAX_QTY = 10;

    public const MAX_LINES = 30;

    /** @return array<int,int> */
    public static function items(): array
    {
        $raw = session()->get('cart');
        if (! is_array($raw)) {
            return [];
        }

        $cart = [];
        foreach ($raw as $pid => $qty) {
            if (is_int($pid) || ctype_digit((string) $pid)) {
                $cart[(int) $pid] = max(1, min(self::MAX_QTY, (int) $qty));
            }
        }

        return $cart;
    }

    /** @param array<int,int> $cart */
    public static function save(array $cart): void
    {
        session()->put('cart', $cart);
    }

    /**
     * Dòng giỏ hàng với giá hiện tại trong CSDL. Sản phẩm đã ẩn/xóa bị bỏ qua.
     *
     * @param  array<int,int>  $cart
     * @return array<int,array{product:Product,qty:int,line_total:int}>
     */
    public static function lines(array $cart): array
    {
        if ($cart === []) {
            return [];
        }
        $products = Product::query()
            ->whereIn('id', array_keys($cart))
            ->where('is_active', true)
            ->get()
            ->keyBy('id');

        $lines = [];
        foreach ($cart as $pid => $qty) {
            $product = $products->get($pid);
            if ($product !== null) {
                $lines[] = [
                    'product' => $product,
                    'qty' => $qty,
                    'line_total' => (int) $product->price * $qty,
                ];
            }
        }

        return $lines;
    }

    /** @param array<int,array{line_total:int}> $lines */
    public static function subtotal(array $lines): int
    {
        return array_sum(array_column($lines, 'line_total'));
    }

    public static function shippingFor(int $subtotal): int
    {
        return $subtotal >= (int) config('payments.shipping.free_from')
            ? 0
            : (int) config('payments.shipping.fee');
    }

    /** Đọc số lượng từ form, kẹp vào [1, MAX_QTY]; trả về $default nếu không phải số. */
    public static function parseQty(mixed $raw, int $default = 1): int
    {
        if (is_int($raw)) {
            return max(1, min(self::MAX_QTY, $raw));
        }
        if (is_string($raw) && preg_match('/^\s*[+-]?\d{1,9}\s*$/', $raw) === 1) {
            return max(1, min(self::MAX_QTY, (int) $raw));
        }

        return $default;
    }

    public static function requestPid(Request $request, string $key): ?int
    {
        $raw = $request->input($key);
        if (is_int($raw)) {
            return $raw;
        }

        return is_string($raw) && ctype_digit($raw) ? (int) $raw : null;
    }

    /** Tài khoản quản trị không mua hàng (như customer_only bản Flask); khách vãng lai vẫn được. */
    public static function adminRedirect(Request $request): ?RedirectResponse
    {
        if ($request->user()?->is_admin !== true) {
            return null;
        }

        return redirect()->route('admin.dashboard')
            ->with('warning', 'Tài khoản quản trị không dùng để mua hàng. Vui lòng dùng tài khoản khách hàng.');
    }
}
