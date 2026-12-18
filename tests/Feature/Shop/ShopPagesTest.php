<?php

namespace Tests\Feature\Shop;

use App\Models\Category;
use App\Models\Product;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ShopPagesTest extends TestCase
{
    use RefreshDatabase;
    use ShopFixtures;

    public function test_home_lists_active_products(): void
    {
        $product = $this->makeProduct(['name' => 'Laptop Thử Nghiệm Alpha']);

        $this->get(route('shop.home'))
            ->assertOk()
            ->assertSee('Laptop Thử Nghiệm Alpha')
            ->assertSee(route('shop.product', ['slug' => $product->slug]), false);
    }

    public function test_product_page_renders_for_active_product(): void
    {
        $product = $this->makeProduct(['name' => 'Chuột Beta']);

        $this->get(route('shop.product', ['slug' => $product->slug]))
            ->assertOk()
            ->assertSee('Chuột Beta');
    }

    /** Hồi quy lỗi 2 (báo cáo III.6.2): @if dính liền chữ không được biên dịch và hiện thô trên trang. */
    public function test_product_and_cart_pages_render_no_raw_blade_directives(): void
    {
        $product = $this->makeProduct([
            'name' => 'Card đồ họa Delta',
            'price' => (int) config('payments.shipping.free_from') + 1000,
            'stock' => 3,
        ]);

        $this->get(route('shop.product', ['slug' => $product->slug]))
            ->assertOk()
            ->assertSee('Miễn phí giao hàng')
            ->assertDontSee('@if', false)
            ->assertDontSee('@endif', false);

        $this->post(route('cart.add'), ['product_id' => $product->id, 'qty' => 1])->assertRedirect();
        $this->get(route('cart.view'))
            ->assertOk()
            ->assertSee('Chỉ còn 3 sản phẩm')
            ->assertDontSee('@if', false)
            ->assertDontSee('@endif', false);
    }

    public function test_inactive_product_is_not_found(): void
    {
        $product = $this->makeProduct(['is_active' => false]);

        $this->get(route('shop.product', ['slug' => $product->slug]))->assertNotFound();
    }

    public function test_category_page_shows_only_its_products(): void
    {
        $category = \Database\Factories\CategoryFactory::new()->create(['slug' => 'laptop-test', 'name' => 'Laptop test']);
        $inCategory = $this->makeProduct(['category_id' => $category->id, 'name' => 'Trong danh mục']);
        $this->makeProduct(['name' => 'Ngoài danh mục']);

        $this->get(route('shop.category', ['slug' => 'laptop-test']))
            ->assertOk()
            ->assertSee($inCategory->name)
            ->assertDontSee('Ngoài danh mục');
    }

    public function test_search_finds_matching_product_and_respects_sort_whitelist(): void
    {
        $this->makeProduct(['name' => 'Bàn phím Gamma']);

        $this->get(route('shop.search', ['q' => 'Gamma', 'sort' => 'name']))
            ->assertOk()
            ->assertSee('Bàn phím Gamma');

        $this->get(route('shop.search', ['q' => 'Gamma', 'sort' => 'price_desc; DROP TABLE products']))
            ->assertOk()
            ->assertSee('Bàn phím Gamma');

        $this->assertSame(1, Product::query()->count());
    }

    public function test_static_policy_pages_render(): void
    {
        foreach (['shop.privacy', 'shop.terms', 'shop.returns', 'shop.credits'] as $name) {
            $this->get(route($name))->assertOk();
        }
    }

    public function test_review_requires_login(): void
    {
        $product = $this->makeProduct();

        $this->post(route('shop.review', ['slug' => $product->slug]), ['rating' => 5, 'content' => 'Sản phẩm tốt'])
            ->assertRedirect();
        $this->assertDatabaseCount('reviews', 0);
    }
}
