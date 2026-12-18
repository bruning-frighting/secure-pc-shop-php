<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Order;
use App\Models\Product;
use App\Support\Address;
use DomainException;
use Illuminate\Support\Facades\DB;

/**
 * Tạo đơn từ giỏ hàng. Giá và tồn kho luôn đọc lại từ DB, khóa dòng sản phẩm (A06).
 */
final class CheckoutService
{
    public const MAX_QTY = 10;

    /** Phương thức trả trước: đơn chờ thanh toán (awaiting_payment) trước khi xử lý. Khác GATEWAY_METHODS của CheckoutController. */
    private const PREPAID_METHODS = ['bank', 'vnpay', 'momo'];

    /**
     * @param  array<int,int>  $cart  [productId => qty]
     * @param  array{recipient_name:string,phone:string,email:string,province:string,ward:string,street:string,note:string,payment_method:string}  $data
     *
     * @throws DomainException  khi giỏ trống, sản phẩm không bán được hoặc thiếu tồn kho
     */
    public static function placeOrder(array $cart, array $data, ?int $userId): Order
    {
        if ($cart === []) {
            throw new DomainException('Giỏ hàng đang trống.');
        }

        return DB::transaction(function () use ($cart, $data, $userId): Order {
            ksort($cart);
            $subtotal = 0;
            $items = [];

            foreach ($cart as $pid => $qty) {
                $qty = (int) $qty;
                $product = Product::query()->whereKey((int) $pid)->lockForUpdate()->first();
                if ($product === null || ! $product->is_active) {
                    throw new DomainException('Có sản phẩm trong giỏ không còn bán, vui lòng kiểm tra lại.');
                }
                if ($qty < 1 || $qty > self::MAX_QTY) {
                    throw new DomainException('Số lượng không hợp lệ.');
                }
                if ($product->stock < $qty) {
                    throw new DomainException(
                        'Sản phẩm “'.$product->name.'” chỉ còn '.$product->stock.' chiếc.'
                    );
                }

                $product->stock = $product->stock - $qty;
                $product->save();

                $unit = (int) $product->price;
                $subtotal += $unit * $qty;
                $items[] = [
                    'product_id' => $product->id,
                    'product_name' => $product->name,
                    'unit_price' => $unit,
                    'quantity' => $qty,
                ];
            }

            $fee = $subtotal >= (int) config('payments.shipping.free_from') ? 0 : (int) config('payments.shipping.fee');
            $method = $data['payment_method'];
            $status = in_array($method, self::PREPAID_METHODS, true) ? 'awaiting_payment' : 'pending';

            $order = Order::query()->create([
                'order_code' => self::newOrderCode(),
                'user_id' => $userId,
                'status' => $status,
                'payment_method' => $method,
                'payment_status' => 'unpaid',
                'subtotal' => $subtotal,
                'shipping_fee' => $fee,
                'total' => $subtotal + $fee,
                'recipient_name' => $data['recipient_name'],
                'phone_enc' => FieldCrypto::encrypt($data['phone']),
                'email_enc' => FieldCrypto::encrypt($data['email']),
                'province_code' => $data['province'],
                'ward_code' => $data['ward'],
                'address_enc' => FieldCrypto::encrypt(
                    Address::fullAddress($data['street'], $data['province'], $data['ward'])
                ),
                'note' => $data['note'],
                'created_at' => now(),
            ]);
            $order->items()->createMany($items);

            return $order;
        });
    }

    /** Mã đơn: "PC" + 10 ký tự A-Z0-9, sinh bằng CSPRNG, kiểm tra trùng. */
    private static function newOrderCode(): string
    {
        $alphabet = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ0123456789';
        do {
            $code = 'PC';
            for ($i = 0; $i < 10; $i++) {
                $code .= $alphabet[random_int(0, strlen($alphabet) - 1)];
            }
        } while (Order::query()->where('order_code', $code)->exists());

        return $code;
    }
}
