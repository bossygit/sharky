<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Catalog\Domain\Models\Product;
use App\Modules\Catalog\Domain\Models\Variant;
use App\Modules\Commerce\Application\WhatsAppOrderMessage;
use App\Modules\Commerce\Application\WhatsAppOrderService;
use App\Modules\Commerce\Domain\Models\CommerceSetting;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * État « Sur commande » : catalogue sans stock propre depuis la fin du partenariat avec la
 * parapharmacie. Le produit se commande sans limite de stock, avec un délai affiché, et la
 * boutique le fait venir après la commande.
 */
class OnOrderAvailabilityTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config([
            'commerce.whatsapp.enabled' => true,
            'commerce.whatsapp.number' => '242069937491',
            'services.analytics.ga4_id' => null,
        ]);
    }

    public function test_migration_moves_products_shown_in_stock_to_on_order_and_keeps_stock_values(): void
    {
        $inStock = $this->variant('en-stock', stock: 12);
        $untracked = $this->variant('non-suivi', stock: null);
        $soldOut = $this->variant('rupture', stock: 0);
        $inactive = $this->variant('inactif', stock: 8, status: 'inactive');
        $deleted = $this->variant('supprime', stock: 5);
        $deleted->delete();

        $migration = require database_path('migrations/modules/catalog/2026_12_06_000100_add_on_order_to_variants.php');
        $this->assertSame(2, $migration->markInStockAsOnOrder());

        $rows = DB::table('variants')->pluck('on_order', 'id')->map(fn ($v) => (bool) $v);
        $this->assertTrue($rows[$inStock->id]);
        $this->assertTrue($rows[$untracked->id]);
        $this->assertFalse($rows[$soldOut->id], 'une rupture reste une rupture');
        $this->assertFalse($rows[$inactive->id]);
        $this->assertFalse($rows[$deleted->id]);
        $this->assertSame(12, $inStock->fresh()->stock, 'stock conservé : la migration est réversible');
    }

    public function test_product_page_shows_the_on_order_state_with_its_delay_and_keeps_both_buttons(): void
    {
        $this->variant('savon', stock: 0, onOrder: true);

        $this->get('/produits/savon')->assertOk()
            ->assertSee('<span class="badge on-order">Sur commande</span>', false)
            ->assertSee('Nous le faisons venir pour vous&nbsp;: livraison sous <strong>2 à 5 jours</strong>, après confirmation de la disponibilité sur WhatsApp.', false)
            ->assertSee('Ajouter au panier')
            ->assertSee('Commander sur WhatsApp')
            ->assertSee('"availability": "https://schema.org/BackOrder"', false)
            ->assertSee('content="https://schema.org/BackOrder"', false)
            ->assertDontSee('Demander sur WhatsApp')
            ->assertDontSee('>En stock<', false);

        CommerceSetting::setValue('on_order_delay', '3 à 7 jours');
        $this->get('/produits/savon')->assertSee('livraison sous <strong>3 à 7 jours</strong>', false);

        config(['commerce.whatsapp.enabled' => false]);
        $this->get('/produits/savon')->assertOk()
            ->assertSee('livraison sous <strong>3 à 7 jours</strong>.', false)
            ->assertDontSee('confirmation de la disponibilité sur WhatsApp');
    }

    public function test_on_order_product_can_be_ordered_beyond_its_stock_and_the_message_says_so(): void
    {
        $onOrder = $this->variant('savon', stock: 0, onOrder: true, price: 3900);
        $tracked = $this->variant('creme', stock: 4, price: 2000);

        $this->post(route('cart.add'), ['variant_id' => $onOrder->id, 'quantity' => 5])->assertSessionHasNoErrors()->assertSessionMissing('error');
        $this->post(route('cart.add'), ['variant_id' => $tracked->id, 'quantity' => 1]);

        $cart = $this->get(route('cart.show'))->assertOk();
        $cart->assertSee('<span class="line-note">Sur commande · livraison sous 2 à 5 jours</span>', false);
        $this->assertSame(1, substr_count($cart->getContent(), 'class="line-note"'), 'seul le produit sur commande est signalé');

        $order = app(WhatsAppOrderService::class)->place([$onOrder->id => 5, $tracked->id => 1]);
        $text = app(WhatsAppOrderMessage::class)->text($order->fresh());

        $this->assertStringContainsString('- Produit savon × 5 : 19 500 FCFA (sur commande)', $text);
        $this->assertStringContainsString('- Produit creme × 1 : 2 000 FCFA'."\n", $text);
        $this->assertStringContainsString("Livraison (Brazzaville) : offerte\nTotal : 21 500 FCFA\nProduits sur commande : livraison sous 2 à 5 jours.", $text);
    }

    public function test_message_without_on_order_items_is_unchanged(): void
    {
        $tracked = $this->variant('creme', stock: 4, price: 2000);
        $order = app(WhatsAppOrderService::class)->place([$tracked->id => 1]);

        $this->assertStringNotContainsString('sur commande', app(WhatsAppOrderMessage::class)->text($order));
    }

    public function test_confirming_then_cancelling_leaves_on_order_stock_untouched(): void
    {
        $onOrder = $this->variant('savon', stock: 3, onOrder: true);
        $tracked = $this->variant('creme', stock: 4);
        $order = app(WhatsAppOrderService::class)->place([$onOrder->id => 5, $tracked->id => 1]);
        $admin = User::factory()->create(['role' => 'admin']);

        $this->actingAs($admin)->post(route('admin.orders.status', $order), ['status' => 'preparing'])->assertSessionHas('success');
        $this->assertSame(3, $onOrder->fresh()->stock, 'sur commande : rien à décompter, même au-delà du stock');
        $this->assertSame(3, $tracked->fresh()->stock);

        $this->actingAs($admin)->get(route('admin.orders.show', $order))->assertOk()
            ->assertSee('<span class="badge">sur commande</span>', false)
            ->assertSee('ne décomptent pas de stock', false);

        $this->actingAs($admin)->post(route('admin.orders.status', $order), ['status' => 'cancelled']);
        $this->assertSame(3, $onOrder->fresh()->stock, 'rien à restituer');
        $this->assertSame(4, $tracked->fresh()->stock);
    }

    public function test_cards_and_home_example_treat_on_order_products_as_orderable(): void
    {
        $this->variant('savon', stock: 0, onOrder: true, price: 3900, featured: true);
        $this->variant('epuise', stock: 0, price: 1500);

        $html = $this->get('/')->assertOk()->getContent();

        $this->assertSame(1, substr_count($html, '<span class="tag-out">Indisponible</span>'), 'seul le produit épuisé');
        $this->assertStringContainsString('– Produit savon × 1&nbsp;: '.Variant::formatXaf(3900).' (sur commande)', $html);
    }

    public function test_out_of_stock_and_inactive_variants_are_not_orderable_even_on_order(): void
    {
        $soldOut = $this->variant('epuise', stock: 0);
        $inactive = $this->variant('inactif', stock: 0, onOrder: true, status: 'inactive');

        $this->assertFalse($soldOut->isOrderable());
        $this->assertSame('OutOfStock', $soldOut->availability());
        $this->assertFalse($inactive->isOrderable());
        $this->assertSame('OutOfStock', $inactive->availability());

        $this->post(route('cart.add'), ['variant_id' => $soldOut->id, 'quantity' => 1])->assertSessionHas('error');
    }

    public function test_admin_switches_a_product_on_order_and_sets_the_delay(): void
    {
        $variant = $this->variant('savon', stock: 2);
        $admin = User::factory()->create(['role' => 'admin']);
        $form = ['title' => 'Produit savon', 'price_minor' => 3900, 'sku' => $variant->sku];

        $this->actingAs($admin)->get(route('admin.products.edit', $variant->product))->assertOk()
            ->assertSee('name="on_order" value="1"', false)
            ->assertSee('livraison sous 2 à 5 jours', false);

        $this->actingAs($admin)->put(route('admin.products.update', $variant->product), $form + ['on_order' => '1']);
        $this->assertTrue($variant->fresh()->on_order);

        $this->actingAs($admin)->put(route('admin.products.update', $variant->product), $form);
        $this->assertTrue($variant->fresh()->on_order, 'champ absent : état inchangé');

        $this->actingAs($admin)->put(route('admin.products.update', $variant->product), $form + ['on_order' => '0']);
        $this->assertFalse($variant->fresh()->on_order);

        $this->actingAs($admin)->put(route('admin.commerce.settings.update'), ['shipping_fee_minor' => 1500, 'on_order_delay' => ' 1 semaine '])
            ->assertSessionHas('success');
        $this->assertSame('1 semaine', CommerceSetting::onOrderDelay());

        $this->actingAs($admin)->put(route('admin.commerce.settings.update'), ['shipping_fee_minor' => 1500, 'on_order_delay' => ''])
            ->assertSessionHasErrors('on_order_delay');
        $this->assertSame('1 semaine', CommerceSetting::onOrderDelay());
    }

    private function variant(
        string $slug,
        ?int $stock,
        bool $onOrder = false,
        int $price = 3900,
        string $status = 'active',
        bool $featured = false,
    ): Variant {
        $product = Product::create([
            'uuid' => (string) Str::uuid(),
            'origin' => 'backoffice',
            'canonical_path' => '/produits/'.$slug,
            'slug' => $slug,
            'title' => 'Produit '.$slug,
            'status' => 'published',
            'published_at' => now(),
            'featured' => $featured,
        ]);

        return Variant::create([
            'product_id' => $product->id,
            'sku' => 'SKU-'.Str::upper(Str::random(6)),
            'price_minor' => $price,
            'currency_code' => 'XAF',
            'is_default' => true,
            'status' => $status,
            'stock' => $stock,
            'on_order' => $onOrder,
        ]);
    }
}
