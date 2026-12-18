<?php

namespace Database\Factories;

use App\Models\Category;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Database\Eloquent\Model;

/** @extends Factory<Category> */
class CategoryFactory extends Factory
{
    protected $model = Category::class;

    public function definition(): array
    {
        $n = fake()->unique()->numberBetween(1, 1_000_000);

        return [
            'name' => 'Danh mục '.$n,
            'slug' => 'danh-muc-'.$n,
            'icon' => 'laptop',
            'sort_order' => 0,
            'is_active' => true,
        ];
    }

    /** Fixture kiểm thử: đặt cả các cột không nằm trong $fillable (is_active, sort_order). */
    public function newModel(array $attributes = []): Category
    {
        return Model::unguarded(fn () => new Category($attributes));
    }
}
