<?php

namespace Tests\Feature\Owasp2025;

use App\Models\Order;
use App\Models\Product;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Auth\CreatesAuthUsers;
use Tests\Feature\Shop\ShopFixtures;
use Tests\TestCase;

/** OWASP Top 10:2025 A05 — Injection (SQLi, XSS, LIKE wildcard, sort injection). */
class A05InjectionTest extends TestCase
{
    use CreatesAuthUsers;
    use RefreshDatabase;
    use ShopFixtures;

    public function test_sql_injection_payload_in_search_returns_nothing_and_breaks_nothing(): void
    {
        $this->makeProduct(['name' => 'Laptop Epsilon']);

        $this->get(route('shop.search', ['q' => "' OR 1=1 --"]))
            ->assertOk()
            ->assertDontSee('Laptop Epsilon');

        $this->assertSame(1, Product::query()->count());
    }

    public function test_like_wildcards_in_search_are_escaped(): void
    {
        $this->makeProduct(['name' => 'Chuột Zeta']);
        $this->makeProduct(['name' => 'Bàn phím Eta']);

        $this->get(route('shop.search', ['q' => '%']))
            ->assertOk()
            ->assertDontSee('Chuột Zeta')
            ->assertDontSee('Bàn phím Eta');

        $this->get(route('shop.search', ['q' => '_']))
            ->assertOk()
            ->assertDontSee('Chuột Zeta');
    }

    public function test_reflected_search_query_is_escaped(): void
    {
        $response = $this->get(route('shop.search', ['q' => '<script>alert(1)</script>']))->assertOk();

        $response->assertDontSee('<script>alert(1)</script>', false);
        $response->assertSee('&lt;script&gt;', false);
    }

    public function test_review_with_html_is_stored_but_rendered_escaped(): void
    {
        $customer = $this->makeUser();
        $product = $this->makeProduct(['name' => 'Tai nghe Theta', 'stock' => 5]);
        $this->useArrayMailer();
        $this->signIn($customer);
        $this->withSession(['cart' => [$product->id => 1]])->post('/thanh-toan', $this->checkoutPayload());
        // Chỉ đơn đã giao xong / đã thanh toán mới được đánh giá.
        \App\Models\Order::query()->latest('id')->firstOrFail()->forceFill(['status' => 'completed'])->save();

        $this->post(route('shop.review', ['slug' => $product->slug]), [
            'rating' => 5,
            'content' => '<img src=x onerror=alert(1)>',
        ]);
        $this->assertDatabaseHas('reviews', ['product_id' => $product->id, 'content' => '<img src=x onerror=alert(1)>']);

        $response = $this->get(route('shop.product', ['slug' => $product->slug]))->assertOk();
        $response->assertSee('&lt;img', false);
        $response->assertDontSee('<img src=x', false);
    }

    public function test_order_recipient_name_with_markup_is_rejected(): void
    {
        $product = $this->makeProduct(['stock' => 5]);

        $this->withSession(['cart' => [$product->id => 1]])
            ->post('/thanh-toan', $this->checkoutPayload(['recipient_name' => '<img src=x onerror=alert(1)>']))
            ->assertSessionHasErrors('recipient_name');

        $this->assertSame(0, Order::query()->count());
    }

    public function test_sort_parameter_cannot_inject_sql(): void
    {
        $this->makeProduct(['name' => 'Ổ cứng Iota']);

        $this->get(route('shop.search', ['q' => 'Iota', 'sort' => '(SELECT 1); DROP TABLE products; --']))
            ->assertOk()
            ->assertSee('Ổ cứng Iota');

        $this->assertSame(1, Product::query()->count());
    }

    public function test_product_id_string_cannot_inject_into_cart(): void
    {
        $this->post(route('cart.add'), ['product_id' => '1 OR 1=1', 'qty' => 1]);

        $this->assertEmpty(session('cart', []));
    }
}
