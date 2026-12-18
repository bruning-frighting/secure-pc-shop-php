<?php

namespace Database\Factories;

use App\Models\Category;
use App\Models\Product;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Database\Eloquent\Model;

/** @extends Factory<Product> */
class ProductFactory extends Factory
{
    protected $model = Product::class;

    public function definition(): array
    {
        $n = fake()->unique()->numberBetween(1, 1_000_000);

        return [
            'category_id' => Category::factory(),
            'sku' => 'SKU-'.$n,
            'name' => 'Sản phẩm '.$n,
            'slug' => 'san-pham-'.$n,
            'brand' => 'SecurePC',
            'short_desc' => 'Mô tả ngắn',
            'description' => 'Mô tả sản phẩm',
            'specs' => '',
            'highlights' => '',
            'price' => 1_000_000,
            'old_price' => null,
            'stock' => 10,
            'warranty_months' => 12,
            'image' => null,
            'is_active' => true,
            'is_featured' => false,
        ];
    }

    /** Fixture kiểm thử: đặt cả các cột không nằm trong $fillable (is_active, stock, ...). */
    public function newModel(array $attributes = []): Product
    {
        return Model::unguarded(fn () => new Product($attributes));
    }
}
