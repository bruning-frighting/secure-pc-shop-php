<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\Category;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\PaymentTransaction;
use App\Models\Product;
use App\Models\ProductImage;
use App\Models\User;
use App\Services\Passwords;
use Database\Factories\CategoryFactory;
use Database\Factories\OrderFactory;
use Database\Factories\ProductFactory;
use Database\Factories\UserFactory;
use Illuminate\Database\Seeder;

/** Dữ liệu mẫu chỉ để chụp ảnh minh họa báo cáo. Không chạy ngoài môi trường local. */
final class DemoSeeder extends Seeder
{
    public function run(): void
    {
        if (! app()->environment('local')) {
            throw new \RuntimeException('DemoSeeder chỉ chạy ở local');
        }

        $cats = [];
        foreach ([['CPU', 'cpu', 'cpu'], ['VGA', 'vga', 'gpu'], ['RAM', 'ram', 'ram'], ['SSD', 'ssd', 'ssd']] as $i => [$name, $slug, $icon]) {
            $cats[$slug] = (new CategoryFactory)->create(['name' => $name, 'slug' => $slug, 'icon' => $icon, 'sort_order' => $i]);
        }

        // [danh mục, tên, slug ảnh trong public/uploads, hãng, giá]
        $rows = [
            ['cpu', 'AMD Ryzen 5 5600X', 'p-amd-ryzen-5-5600x-0.webp', 'AMD', 3290000],
            ['cpu', 'AMD Ryzen 9 7950X', 'p-amd-ryzen-9-7950x-0.webp', 'AMD', 12490000],
            ['cpu', 'Intel Core i7-12700K', 'p-intel-core-i7-12700k-0.webp', 'Intel', 7190000],
            ['vga', 'AMD Radeon RX 7900 XTX', 'p-radeon-rx-7900-xtx-0.webp', 'AMD', 24990000],
            ['vga', 'AMD Radeon RX 7000 Series', 'p-amd-radeon-rx-7000-series-video-cards-3.webp', 'AMD', 14990000],
            ['ram', 'RAM DDR5 16GB 5600MHz', 'p-ddr5-sdram-0.webp', 'Kingston', 1890000],
            ['ram', 'RAM DDR5 32GB 6000MHz', 'p-ddr5-sdram-2.webp', 'Corsair', 3490000],
            ['ram', 'RAM DDR5 64GB 5600MHz', 'p-ddr5-sdram-5.webp', 'G.Skill', 6290000],
            ['ssd', 'SSD Crucial 1TB NVMe', 'p-crucial-solid-state-drives-2.webp', 'Crucial', 2290000],
            ['ssd', 'SSD Kingston 500GB', 'p-kingston-solid-state-drives-1.webp', 'Kingston', 1190000],
            ['ssd', 'SSD Samsung 2TB NVMe', 'p-samsung-solid-state-drives-6.webp', 'Samsung', 4590000],
            ['ssd', 'SSD Western Digital 1TB', 'p-western-digital-ssd-1.webp', 'WD', 2190000],
        ];
        $products = [];
        foreach ($rows as $i => [$cat, $name, $file, $brand, $price]) {
            $p = (new ProductFactory)->create([
                'category_id' => $cats[$cat]->id,
                'sku' => 'DEMO-'.($i + 1),
                'name' => $name,
                'slug' => 'demo-'.($i + 1).'-'.strtolower(preg_replace('/[^A-Za-z0-9]+/', '-', $name)),
                'brand' => $brand,
                'short_desc' => 'Linh kiện '.$cat.' chính hãng, bảo hành 36 tháng.',
                'price' => $price,
                'old_price' => $i % 3 === 0 ? (int) ($price * 1.1) : null,
                'stock' => 20,
                'is_featured' => $i < 6,
            ]);
            ProductImage::unguarded(fn () => ProductImage::create([
                'product_id' => $p->id, 'filename' => $file, 'alt' => $name, 'credit' => '', 'sort_order' => 0, 'is_active' => true,
            ]));
            $products[] = $p;
        }

        (new UserFactory)->admin()->create([
            'email' => 'admin@demo.local', 'full_name' => 'Quản trị viên demo',
            'password_hash' => Passwords::hash('Demo!Admin2025xyz'),
        ]);
        $customer = (new UserFactory)->create([
            'email' => 'khach@demo.local', 'full_name' => 'Nguyễn Văn Khách',
            'password_hash' => Passwords::hash('Demo!Khach2025xyz'),
        ]);

        $cod = (new OrderFactory)->create([
            'user_id' => $customer->id, 'subtotal' => 3290000, 'shipping_fee' => 30000, 'total' => 3320000,
        ]);
        OrderItem::create(['order_id' => $cod->id, 'product_id' => $products[0]->id, 'product_name' => $products[0]->name, 'unit_price' => 3290000, 'quantity' => 1]);

        $paid = (new OrderFactory)->create([
            'user_id' => $customer->id, 'payment_method' => 'vnpay', 'payment_status' => 'paid', 'status' => 'processing',
            'subtotal' => 1890000, 'shipping_fee' => 30000, 'total' => 1920000, 'paid_at' => now(),
        ]);
        OrderItem::create(['order_id' => $paid->id, 'product_id' => $products[5]->id, 'product_name' => $products[5]->name, 'unit_price' => 1890000, 'quantity' => 1]);
        PaymentTransaction::create([
            'order_id' => $paid->id, 'provider' => 'vnpay', 'txn_ref' => $paid->order_code.'-1', 'amount' => 1920000,
            'status' => 'success', 'gateway_txn_no' => 'MOCK0001', 'response_code' => '00', 'created_at' => now(), 'updated_at' => now(),
        ]);
    }
}
