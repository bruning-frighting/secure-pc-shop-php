<?php

namespace Database\Factories;

use App\Models\Order;
use App\Services\FieldCrypto;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Database\Eloquent\Model;

/** @extends Factory<Order> */
class OrderFactory extends Factory
{
    protected $model = Order::class;

    public function definition(): array
    {
        $n = fake()->unique()->numberBetween(1, 1_000_000);

        return [
            'order_code' => 'SPC'.str_pad((string) $n, 8, '0', STR_PAD_LEFT),
            'user_id' => null,
            'status' => 'pending',
            'payment_method' => 'cod',
            'payment_status' => 'unpaid',
            'subtotal' => 1_000_000,
            'shipping_fee' => 0,
            'total' => 1_000_000,
            'recipient_name' => 'Khách hàng thử nghiệm',
            'phone_enc' => FieldCrypto::encrypt('0912345678'),
            'email_enc' => FieldCrypto::encrypt('khach@example.com'),
            'province_code' => '01',
            'ward_code' => '00001',
            'address_enc' => FieldCrypto::encrypt('Số 1, đường thử nghiệm'),
            'note' => '',
        ];
    }

    /** Fixture kiểm thử: đặt cả các cột không nằm trong $fillable (status, payment_status, ...). */
    public function newModel(array $attributes = []): Order
    {
        return Model::unguarded(fn () => new Order($attributes));
    }
}
