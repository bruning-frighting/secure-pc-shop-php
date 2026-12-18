<?php

namespace Tests\Feature\Admin;

use App\Models\Category;
use App\Models\Order;
use App\Models\Product;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Auth\CreatesAuthUsers;
use Tests\TestCase;

class AdminAccessTest extends TestCase
{
    use CreatesAuthUsers;
    use RefreshDatabase;

    public function test_admin_pages_render_for_admin(): void
    {
        $category = Category::factory()->create();
        Product::factory()->create(['category_id' => $category->id]);
        Order::factory()->create();

        $this->signIn($this->makeUser(['role' => 'admin', 'totp_enabled' => true]));

        foreach ([
            'admin.dashboard', 'admin.products', 'admin.product_new', 'admin.categories',
            'admin.orders', 'admin.users', 'admin.logs',
        ] as $name) {
            $this->get(route($name))->assertOk();
        }
    }

    public function test_admin_product_edit_and_category_edit_render(): void
    {
        $category = Category::factory()->create();
        $product = Product::factory()->create(['category_id' => $category->id]);

        $this->signIn($this->makeUser(['role' => 'admin', 'totp_enabled' => true]));

        $this->get(route('admin.product_edit', ['pid' => $product->id]))->assertOk();
        $this->get(route('admin.category_edit', ['cid' => $category->id]))->assertOk();
    }

    public function test_customer_gets_403_on_admin_pages(): void
    {
        $this->signIn($this->makeUser());

        $this->get(route('admin.dashboard'))->assertForbidden();
        $this->get(route('admin.users'))->assertForbidden();
    }
}
