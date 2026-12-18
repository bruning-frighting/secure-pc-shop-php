<?php

namespace Tests\Feature\Shop;

use App\Models\Order;
use App\Models\Product;
use App\Support\Address;

/** Fixture dùng chung cho test cửa hàng: sản phẩm, dữ liệu đặt hàng hợp lệ, cấu hình cổng thanh toán giả lập. */
trait ShopFixtures
{
    protected function makeProduct(array $attrs = []): Product
    {
        return \Database\Factories\ProductFactory::new()->create($attrs);
    }

    /** Dữ liệu form đặt hàng hợp lệ (tỉnh/phường lấy từ danh mục thật). */
    protected function checkoutPayload(array $overrides = []): array
    {
        $province = (string) collect(Address::provinceChoices())->keys()->first(fn ($k) => (string) $k !== '');
        $ward = (string) collect(Address::wardChoices($province))->keys()->first(fn ($k) => (string) $k !== '');

        return array_merge([
            'recipient_name' => 'Nguyễn Văn An',
            'phone' => '0912345678',
            'email' => 'buyer@example.com',
            'province' => $province,
            'ward' => $ward,
            'street' => 'Số 12 Trần Duy Hưng',
            'note' => '',
            'payment_method' => 'cod',
        ], $overrides);
    }

    /** Cấu hình cổng thanh toán ở chế độ giả lập với bí mật cố định cho test. */
    protected function useMockGateways(): void
    {
        config([
            'payments.mock.enabled' => true,
            'payments.mock.secret' => 'test-mock-secret-0123456789',
            'payments.vnpay.tmn_code' => '',
            'payments.vnpay.hash_secret' => '',
            'payments.momo.partner_code' => '',
            'payments.momo.access_key' => '',
            'payments.momo.secret_key' => '',
        ]);
    }

    protected function latestOrder(): Order
    {
        return Order::query()->latest('id')->firstOrFail();
    }
}
