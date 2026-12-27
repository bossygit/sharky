<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Modules\Catalog\Domain\Models\Category;
use App\Modules\Catalog\Domain\Models\Product;
use App\Modules\Catalog\Domain\Models\Variant;
use App\Modules\Commerce\Application\WhatsAppOrderMessage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Nouveau design de la vitrine (Aqua Splash / Surf Spray) : contenus qui dépendent des données
 * et du mode WhatsApp. La mise en forme elle-même est vérifiée par captures d'écran.
 */
class StorefrontDesignTest extends TestCase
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

    public function test_whatsapp_number_is_displayed_in_congolese_format(): void
    {
        $message = app(WhatsAppOrderMessage::class);
        $this->assertSame('+242 06 993 74 91', $message->displayNumber());
        $this->assertSame('https://wa.me/242069937491', $message->contactUrl());

        config(['commerce.whatsapp.number' => '+33 6 12 34 56 78']);
        $this->assertSame('+33612345678', $message->displayNumber());
    }

    public function test_header_and_footer_offer_a_tracked_whatsapp_contact(): void
    {
        $html = $this->get('/')->assertOk()->getContent();

        $this->assertSame(2, substr_count($html, 'href="https://wa.me/242069937491"'), 'bandeau et pied de page');
        $this->assertStringContainsString('WhatsApp +242 06 993 74 91', $html);
        $this->assertStringContainsString('data-ga-params="'.e(json_encode(['emplacement' => 'bandeau'])).'"', $html);
        $this->assertStringContainsString('data-ga-params="'.e(json_encode(['emplacement' => 'pied_de_page'])).'"', $html);
    }

    public function test_hero_example_uses_a_real_in_stock_product_and_its_price(): void
    {
        $this->product('rupture', 'Savon épuisé', price: 1500, stock: 0, featured: true);
        $this->product('dispo', 'Crème disponible', price: 4200, stock: 5, featured: true);

        $this->get('/')->assertOk()
            ->assertSee('commandés <em>en un message</em>', false)
            ->assertSee('– Crème disponible × 1', false)
            ->assertSee(Variant::formatXaf(4200), false)
            ->assertDontSee('– Savon épuisé × 1', false);
    }

    public function test_hero_conversation_is_complete_without_javascript(): void
    {
        $this->product('dispo', 'Crème disponible', price: 4200, stock: 5, featured: true);

        $html = $this->get('/')->assertOk()->getContent();

        // Les classes qui masquent puis animent les bulles ne sont posées que par le script.
        $this->assertStringContainsString('<figure class="chat" aria-label="Exemple de commande sur WhatsApp">', $html);
        $this->assertSame(4, substr_count($html, '<span class="chat-line'));
        $this->assertStringContainsString("matchMedia('(prefers-reduced-motion: reduce)')", $html);
    }

    public function test_without_whatsapp_the_home_page_keeps_the_previous_promise(): void
    {
        config(['commerce.whatsapp.enabled' => false]);
        $this->product('dispo', 'Crème disponible', price: 4200, stock: 5, featured: true);

        $this->get('/')->assertOk()
            ->assertDontSee('wa.me', false)
            ->assertDontSee('en un message')
            ->assertDontSee('is-waiting\', \'is-playing', false)
            ->assertSee('livrés à Brazzaville')
            ->assertSee('Paiement Airtel Money, MTN MoMo ou à la livraison.');
    }

    public function test_home_page_groups_aisles_by_family(): void
    {
        $face = Category::create(['name' => 'Visage', 'slug' => 'visage', 'sort_order' => 1]);
        Category::create(['name' => 'Sérum', 'slug' => 'serum', 'parent_id' => $face->id, 'sort_order' => 2]);
        Category::create(['name' => 'Crème', 'slug' => 'creme', 'parent_id' => $face->id, 'sort_order' => 1]);

        $html = $this->get('/')->assertOk()->getContent();

        $this->assertMatchesRegularExpression('#<h3><a href="/product/visage">Visage</a></h3>\s*<ul>\s*<li><a href="/product/creme">Crème</a></li>\s*<li><a href="/product/serum">Sérum</a></li>#u', $html);
        // Famille présente dans le bandeau d'accueil, avec le lien vers l'index.
        $this->assertStringContainsString('<li><a href="/product/visage">Visage</a></li>', $html);
        $this->assertStringContainsString('href="#rayons"', $html);
    }

    public function test_product_cards_flag_out_of_stock_products(): void
    {
        $this->product('rupture', 'Savon épuisé', price: 1500, stock: 0);
        $this->product('dispo', 'Crème disponible', price: 4200, stock: 5);

        $html = $this->get('/')->assertOk()->getContent();

        $this->assertSame(1, substr_count($html, '<span class="tag-out">Indisponible</span>'));
    }

    public function test_display_font_is_self_hosted_and_preloaded(): void
    {
        $this->get('/')->assertOk()
            ->assertSee('<link rel="preload" href="/fonts/bodoni-moda-latin-500-normal.woff2" as="font" type="font/woff2" crossorigin>', false)
            ->assertDontSee('fonts.googleapis.com', false);

        foreach (['bodoni-moda-latin-500-normal.woff2', 'bodoni-moda-latin-500-italic.woff2', 'OFL-bodoni-moda.txt'] as $file) {
            $this->assertFileExists(public_path('fonts/'.$file));
        }
    }

    public function test_add_to_cart_animation_is_loaded_only_when_the_product_can_be_added(): void
    {
        $this->product('dispo', 'Crème disponible', price: 4200, stock: 5);
        $this->product('rupture', 'Savon épuisé', price: 1500, stock: 0);

        $this->get('/produits/dispo')->assertOk()->assertSee('/js/nasande-cart-fly.js?v=', false);
        $this->get('/produits/rupture')->assertOk()->assertDontSee('nasande-cart-fly.js', false);
    }

    private function product(string $slug, string $title, int $price, int $stock, bool $featured = false): Product
    {
        $product = Product::create([
            'uuid' => (string) Str::uuid(),
            'origin' => 'backoffice',
            'canonical_path' => '/produits/'.$slug,
            'slug' => $slug,
            'title' => $title,
            'status' => 'published',
            'published_at' => now(),
            'featured' => $featured,
        ]);
        Variant::create([
            'product_id' => $product->id,
            'sku' => 'SKU-'.Str::upper(Str::random(6)),
            'price_minor' => $price,
            'currency_code' => 'XAF',
            'is_default' => true,
            'status' => 'active',
            'stock' => $stock,
        ]);

        return $product;
    }
}
