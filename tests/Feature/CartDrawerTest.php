<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Modules\Catalog\Domain\Models\Product;
use App\Modules\Catalog\Domain\Models\Variant;
use App\Modules\Commerce\Application\CartService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Ajout au panier sans quitter la fiche produit et panneau latéral du panier (nasande-cart-fly.js,
 * nasande-cart-drawer.js) : réponses JSON pour le JavaScript, redirections inchangées sans lui.
 */
class CartDrawerTest extends TestCase
{
    use RefreshDatabase;

    private const JSON = ['Accept' => 'application/json', 'X-Requested-With' => 'XMLHttpRequest'];

    protected function setUp(): void
    {
        parent::setUp();
        config([
            'commerce.whatsapp.enabled' => true,
            'commerce.whatsapp.number' => '242069937491',
            'services.analytics.ga4_id' => null,
        ]);
    }

    public function test_adding_from_javascript_stays_on_the_page_and_returns_the_new_count(): void
    {
        $variant = $this->variant('creme', 'Crème', price: 4200, stock: 5);

        $this->post(route('cart.add'), ['variant_id' => $variant->id, 'quantity' => 2], self::JSON)
            ->assertOk()
            ->assertExactJson(['message' => 'Produit ajouté au panier.', 'count' => 2]);

        $this->post(route('cart.add'), ['variant_id' => $variant->id, 'quantity' => 1], self::JSON)
            ->assertOk()
            ->assertJson(['count' => 3]);

        $this->assertSame(3, app(CartService::class)->count());
    }

    public function test_adding_without_javascript_still_goes_to_the_cart_page(): void
    {
        $variant = $this->variant('creme', 'Crème', price: 4200, stock: 5);

        $this->post(route('cart.add'), ['variant_id' => $variant->id, 'quantity' => 1])
            ->assertRedirect(route('cart.show'));
    }

    public function test_missing_stock_is_reported_as_json_without_changing_the_cart(): void
    {
        $variant = $this->variant('creme', 'Crème', price: 4200, stock: 1);

        $this->post(route('cart.add'), ['variant_id' => $variant->id, 'quantity' => 2], self::JSON)
            ->assertStatus(422)
            ->assertExactJson(['message' => 'Stock insuffisant.', 'count' => 0]);

        $this->assertTrue(app(CartService::class)->isEmpty());
    }

    public function test_drawer_lists_the_cart_with_totals_and_whatsapp_order(): void
    {
        $variant = $this->variant('creme', 'Crème hydratante', price: 4200, stock: 5);
        $this->post(route('cart.add'), ['variant_id' => $variant->id, 'quantity' => 2], self::JSON);

        $this->get(route('cart.drawer'))
            ->assertOk()
            ->assertSee('data-cart-count="2"', false)
            ->assertSee('Crème hydratante')
            ->assertSee('8 400 XAF')
            ->assertSee('href="'.url('/produits/creme').'"', false)
            ->assertSee('action="'.route('whatsapp.order.cart').'"', false)
            ->assertSee('data-ga-ecommerce="add_to_cart"', false)
            ->assertSee('data-ga-items="'.e(json_encode([['item_id' => $variant->sku, 'item_name' => 'Crème hydratante', 'price' => 4200, 'quantity' => 2]])).'"', false)
            ->assertSee('Voir le panier en détail')
            ->assertDontSee('<html', false);
    }

    public function test_drawer_quantity_and_remove_buttons_work_from_javascript(): void
    {
        $variant = $this->variant('creme', 'Crème', price: 4200, stock: 5);
        $this->post(route('cart.add'), ['variant_id' => $variant->id, 'quantity' => 2], self::JSON);

        $this->patch(route('cart.update', $variant->id), ['quantity' => 3], self::JSON)
            ->assertOk()->assertJson(['count' => 3]);

        $this->patch(route('cart.update', $variant->id), ['quantity' => 9], self::JSON)
            ->assertStatus(422)->assertJson(['message' => 'Stock insuffisant.', 'count' => 3]);

        $this->delete(route('cart.remove', $variant->id), [], self::JSON)
            ->assertOk()->assertJson(['count' => 0]);

        $this->get(route('cart.drawer'))->assertOk()->assertSee('Votre panier est vide.');
    }

    public function test_header_cart_opens_the_drawer_except_on_the_cart_page(): void
    {
        $this->get('/')->assertOk()
            ->assertSee('id="cart-drawer"', false)
            ->assertSee('data-src="'.route('cart.drawer').'"', false)
            ->assertSee('/js/nasande-cart-drawer.js?v=', false);

        $this->get(route('cart.show'))->assertOk()
            ->assertDontSee('id="cart-drawer"', false)
            ->assertSee('Votre panier est vide.');
    }

    private function variant(string $slug, string $title, int $price, int $stock): Variant
    {
        $product = Product::create([
            'uuid' => (string) Str::uuid(),
            'origin' => 'backoffice',
            'canonical_path' => '/produits/'.$slug,
            'slug' => $slug,
            'title' => $title,
            'status' => 'published',
            'published_at' => now(),
        ]);

        return Variant::create([
            'product_id' => $product->id,
            'sku' => 'SKU-'.Str::upper(Str::random(6)),
            'price_minor' => $price,
            'currency_code' => 'XAF',
            'is_default' => true,
            'status' => 'active',
            'stock' => $stock,
        ]);
    }
}
