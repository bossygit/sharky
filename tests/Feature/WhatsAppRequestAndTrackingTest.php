<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Modules\Catalog\Domain\Models\Product;
use App\Modules\Catalog\Domain\Models\Variant;
use App\Modules\Commerce\Application\WhatsAppOrderMessage;
use App\Modules\Commerce\Domain\Models\Order;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Produit en rupture : « Demander sur WhatsApp » au lieu d'une impasse.
 * Google Analytics : clics WhatsApp comptés (whatsapp_commande, whatsapp_rupture).
 */
class WhatsAppRequestAndTrackingTest extends TestCase
{
    use RefreshDatabase;

    private const WA = 'https://wa.me/242069937491?text=';

    protected function setUp(): void
    {
        parent::setUp();
        config([
            'commerce.whatsapp.enabled' => true,
            'commerce.whatsapp.number' => '242069937491',
            'services.analytics.ga4_id' => null,
        ]);
    }

    // --- Produit en rupture ------------------------------------------------------------------

    public function test_out_of_stock_product_offers_a_prefilled_whatsapp_request(): void
    {
        $this->product('savon', stock: 0);

        $html = $this->get('/produits/savon')->assertOk()
            ->assertSee('Indisponible')
            ->assertSee('Demander sur WhatsApp')
            ->assertSee('rel="noopener nofollow"', false)
            ->assertDontSee('Ajouter au panier')
            ->assertDontSee('Commander sur WhatsApp')
            ->getContent();

        $text = $this->whatsAppText((string) $html);
        $this->assertSame(
            "Bonjour nasande.cg, je suis intéressé(e) par « Produit savon », indiqué indisponible sur le site.\n"
            ."Est-il possible de le commander, ou de me prévenir quand il revient ?\n\n"
            .url('/produits/savon'),
            $text,
        );
    }

    public function test_inactive_variant_is_treated_as_out_of_stock(): void
    {
        $this->product('savon', stock: 5)->update(['status' => 'inactive']);

        $this->get('/produits/savon')->assertOk()->assertSee('Demander sur WhatsApp')->assertDontSee('Ajouter au panier');
    }

    public function test_in_stock_or_untracked_products_do_not_show_the_request_button(): void
    {
        $this->product('savon', stock: 3);
        $this->product('libre', stock: null);

        $this->get('/produits/savon')->assertOk()->assertSee('Ajouter au panier')->assertDontSee('Demander sur WhatsApp');
        $this->get('/produits/libre')->assertOk()->assertSee('Ajouter au panier')->assertDontSee('Demander sur WhatsApp');
    }

    public function test_request_button_follows_the_whatsapp_switch(): void
    {
        config(['commerce.whatsapp.enabled' => false]);
        $this->product('savon', stock: 0);

        $this->get('/produits/savon')->assertOk()->assertSee('Indisponible')->assertDontSee('Demander sur WhatsApp');
    }

    public function test_product_request_message_keeps_special_characters(): void
    {
        $url = (new WhatsAppOrderMessage)->productRequestUrl('L\'Oréal Age Perfect & Co', 'https://nasande.cg/1/2/loreal');

        $this->assertStringStartsWith(self::WA, $url);
        $this->assertStringNotContainsString(' ', $url);
        $this->assertStringContainsString('« L\'Oréal Age Perfect & Co »', rawurldecode(substr($url, strlen(self::WA))));
    }

    // --- Google Analytics ----------------------------------------------------------------------

    public function test_whatsapp_buttons_carry_the_analytics_event_and_the_click_script_is_loaded(): void
    {
        config(['services.analytics.ga4_id' => 'G-TEST123']);
        $savon = $this->product('savon', stock: 5, price: 3900);
        $this->product('rare', stock: 0);

        $this->get('/produits/savon')->assertOk()
            ->assertSee("document.addEventListener('click'", false)
            ->assertSee('data-ga-event="whatsapp_commande"', false)
            ->assertSee('data-ga-unit-value="3900"', false)
            ->assertSee('data-ga-params="'.e(json_encode(['emplacement' => 'fiche_produit', 'produit' => 'Produit savon', 'currency' => 'XAF'])).'"', false)
            ->assertSee('data-ga-ecommerce="add_to_cart"', false)
            ->assertSee('data-ga-currency="XAF"', false)
            ->assertSee('data-ga-items="'.e(json_encode([['item_id' => $savon->sku, 'item_name' => 'Produit savon', 'price' => 3900, 'quantity' => 1]])).'"', false);

        $this->get('/produits/rare')->assertOk()
            ->assertSee('data-ga-event="whatsapp_rupture"', false)
            ->assertSee('data-ga-params="'.e(json_encode(['produit' => 'Produit rare'])).'"', false);

        $this->post(route('cart.add'), ['variant_id' => $savon->id, 'quantity' => 2]);
        $this->get(route('cart.show'))->assertOk()
            ->assertSee('data-ga-event="whatsapp_commande"', false)
            ->assertSee('data-ga-params="'.e(json_encode(['emplacement' => 'panier', 'value' => 7800, 'currency' => 'XAF', 'articles' => 1])).'"', false)
            ->assertSee('data-ga-ecommerce="add_to_cart"', false)
            ->assertSee('data-ga-items="'.e(json_encode([['item_id' => $savon->sku, 'item_name' => 'Produit savon', 'price' => 3900, 'quantity' => 2]])).'"', false);
    }

    public function test_no_analytics_script_without_measurement_id_nor_on_the_order_page(): void
    {
        $this->product('savon', stock: 5);
        $this->get('/produits/savon')->assertOk()->assertDontSee('googletagmanager')->assertDontSee("gtag('event'", false);

        config(['services.analytics.ga4_id' => 'G-TEST123']);
        $this->post(route('whatsapp.order.product'), ['variant_id' => Variant::sole()->id]);
        // ORD-02 : la page de commande (lien personnel) reste sans Google Analytics ; l'ouverture de
        // WhatsApp y est notée dans l'admin (whatsapp_opened_at).
        $this->get(route('order.show', Order::sole()->uuid))->assertOk()
            ->assertDontSee('googletagmanager')->assertDontSee("gtag('event'", false);
    }

    // --- Outils ------------------------------------------------------------------------------

    private function product(string $slug, ?int $stock, int $price = 2500): Variant
    {
        $product = Product::create([
            'uuid' => (string) Str::uuid(),
            'origin' => 'backoffice',
            'canonical_path' => '/produits/'.$slug,
            'slug' => $slug,
            'title' => 'Produit '.$slug,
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

    /** Texte pré-rempli du lien « Demander sur WhatsApp » de la page. */
    private function whatsAppText(string $html): string
    {
        $this->assertSame(1, preg_match('#href="('.preg_quote(self::WA, '#').'[^"]+)"#', $html, $m), 'lien wa.me absent');
        $href = html_entity_decode($m[1], ENT_QUOTES | ENT_HTML5);

        return rawurldecode(substr($href, strlen(self::WA)));
    }
}
