<?php

namespace Tests\Feature\Shop;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Auth\CreatesAuthUsers;
use Tests\TestCase;

class CartTest extends TestCase
{
    use CreatesAuthUsers;
    use RefreshDatabase;
    use ShopFixtures;

    public function test_add_stores_quantity_capped_by_stock_and_limit(): void
    {
        $product = $this->makeProduct(['stock' => 4]);

        $this->post(route('cart.add'), ['product_id' => $product->id, 'qty' => 50])->assertRedirect();

        $this->assertSame(4, session('cart')[$product->id] ?? null);
    }

    public function test_out_of_stock_product_cannot_be_added(): void
    {
        $product = $this->makeProduct(['stock' => 0]);

        $this->post(route('cart.add'), ['product_id' => $product->id, 'qty' => 1])->assertRedirect();

        $this->assertEmpty(session('cart', []));
    }

    public function test_cart_view_shows_database_price_and_line_total(): void
    {
        $product = $this->makeProduct(['name' => 'Màn hình Delta', 'price' => 2_500_000, 'stock' => 9]);

        $this->withSession(['cart' => [$product->id => 2]])
            ->get(route('cart.view'))
            ->assertOk()
            ->assertSee('Màn hình Delta')
            ->assertSee('5.000.000');
    }

    public function test_update_and_remove_change_cart(): void
    {
        $product = $this->makeProduct(['stock' => 9]);

        $this->withSession(['cart' => [$product->id => 1]])
            ->post(route('cart.update'), ['qty_'.$product->id => 3])
            ->assertRedirect();
        $this->assertSame(3, session('cart')[$product->id] ?? null);

        $this->withSession(['cart' => [$product->id => 3]])
            ->post(route('cart.remove', ['pid' => $product->id]))
            ->assertRedirect();
    }

    public function test_admin_is_redirected_away_from_cart(): void
    {
        $admin = $this->makeUser(['role' => 'admin']);
        $this->signIn($admin);

        $this->get(route('cart.view'))->assertRedirect();
    }
}
