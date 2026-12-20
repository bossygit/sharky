<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Catalog\Domain\Models\Product;
use App\Modules\Catalog\Domain\Models\Variant;
use App\Modules\Commerce\Application\SendStockAlertJob;
use App\Modules\Commerce\Application\StockAlertPhone;
use App\Modules\Commerce\Application\StockAlertService;
use App\Modules\Commerce\Domain\Models\Order;
use App\Modules\Commerce\Domain\Models\OrderItem;
use App\Modules\Commerce\Domain\Models\StockAlert;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use RuntimeException;
use Tests\TestCase;

/** Alertes « retour en stock » : inscription sur la fiche produit, puis message WhatsApp au retour. */
class StockAlertTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config([
            'commerce.whatsapp.enabled' => true,
            'commerce.whatsapp.number' => '242069937491',
            'services.analytics.ga4_id' => null,
            'services.whatsapp_cloud.token' => null,
            'services.whatsapp_cloud.phone_number_id' => null,
        ]);
    }

    // --- Fiche produit ------------------------------------------------------------------------

    public function test_out_of_stock_product_offers_the_whatsapp_alert_form(): void
    {
        $this->variant('savon', stock: 0);
        $this->variant('libre', stock: 4);

        $this->get('/produits/savon')->assertOk()
            ->assertSee('Prévenez-moi sur WhatsApp quand il revient')
            ->assertSee(route('stock-alert.store'), false)
            ->assertSee('Demander sur WhatsApp');
        $this->get('/produits/libre')->assertOk()->assertDontSee('Prévenez-moi sur WhatsApp');
    }

    public function test_visitor_subscribes_with_a_local_congolese_number(): void
    {
        $variant = $this->variant('savon', stock: 0);

        $this->post('/alerte-stock', ['variant_id' => $variant->id, 'phone' => '06 993 74 91'])
            ->assertRedirect(url('/produits/savon').'#alerte-stock')
            ->assertSessionHas('stock_alert');
        // Deuxième envoi : toujours une seule alerte.
        $this->post('/alerte-stock', ['variant_id' => $variant->id, 'phone' => '+242 06 993 74 91']);

        $this->assertSame(1, StockAlert::count());
        $alert = StockAlert::first();
        $this->assertSame('242069937491', $alert->phone);
        $this->assertSame(StockAlert::PENDING, $alert->status);

        $this->followingRedirects()
            ->post('/alerte-stock', ['variant_id' => $variant->id, 'phone' => '069937491'])
            ->assertSee('C&#039;est noté', false);
    }

    public function test_invalid_number_and_bots_are_rejected(): void
    {
        $variant = $this->variant('savon', stock: 0);

        $this->post('/alerte-stock', ['variant_id' => $variant->id, 'phone' => '1234'])
            ->assertSessionHasErrors('phone', null, 'stockAlert');
        $this->post('/alerte-stock', ['variant_id' => $variant->id, 'phone' => '069937491', 'website' => 'spam'])
            ->assertSessionHasErrors('website', null, 'stockAlert');

        $this->assertSame(0, StockAlert::count());
    }

    public function test_no_alert_for_an_available_or_unpublished_product(): void
    {
        $available = $this->variant('libre', stock: 3);
        $draft = $this->variant('brouillon', stock: 0);
        $draft->product->update(['status' => 'draft']);

        $this->post('/alerte-stock', ['variant_id' => $available->id, 'phone' => '069937491'])->assertSessionHas('stock_alert');
        $this->post('/alerte-stock', ['variant_id' => $draft->id, 'phone' => '069937491'])->assertNotFound();

        $this->assertSame(0, StockAlert::count());
    }

    public function test_phone_normalization(): void
    {
        $this->assertSame('242069937491', StockAlertPhone::normalize('06 993 74 91'));
        $this->assertSame('242069937491', StockAlertPhone::normalize('06-993-74-91'));
        $this->assertSame('242069937491', StockAlertPhone::normalize('+242 06 993 74 91'));
        $this->assertSame('242069937491', StockAlertPhone::normalize('00242069937491'));
        $this->assertSame('242069937491', StockAlertPhone::normalize('242069937491'));
        $this->assertSame('243812345678', StockAlertPhone::normalize('+243 81 234 5678'));
        $this->assertNull(StockAlertPhone::normalize('812345678'));
        $this->assertNull(StockAlertPhone::normalize('abc'));
        $this->assertNull(StockAlertPhone::normalize('+12'));
    }

    // --- Retour du produit ---------------------------------------------------------------------

    public function test_restock_makes_alerts_ready_for_manual_sending_without_api(): void
    {
        Queue::fake();
        $variant = $this->variant('savon', stock: 0);
        $alert = $this->alert($variant);

        $variant->update(['title' => 'Autre titre']); // sans effet sur la disponibilité
        $this->assertSame(StockAlert::PENDING, $alert->fresh()->status);

        $variant->update(['stock' => 5]);

        $this->assertSame(StockAlert::READY, $alert->fresh()->status);
        $this->assertNotNull($alert->fresh()->ready_at);
        Queue::assertNothingPushed();
    }

    public function test_switching_to_on_order_or_reactivating_also_releases_alerts(): void
    {
        $onOrder = $this->variant('a', stock: 0);
        $inactive = $this->variant('b', stock: 5);
        $inactive->update(['status' => 'inactive']);
        $a = $this->alert($onOrder);
        $b = $this->alert($inactive);

        $onOrder->update(['on_order' => true]);
        $inactive->update(['status' => 'active']);

        $this->assertSame(StockAlert::READY, $a->fresh()->status);
        $this->assertSame(StockAlert::READY, $b->fresh()->status);
    }

    public function test_publishing_the_product_releases_alerts(): void
    {
        $variant = $this->variant('savon', stock: 0);
        $alert = $this->alert($variant);
        $variant->product->update(['status' => 'draft']);
        $variant->update(['stock' => 4]);
        $this->assertSame(StockAlert::PENDING, $alert->fresh()->status);

        $variant->product->update(['status' => 'published']);

        $this->assertSame(StockAlert::READY, $alert->fresh()->status);
    }

    public function test_cancelled_order_restock_releases_alerts(): void
    {
        $variant = $this->variant('savon', stock: 0);
        $alert = $this->alert($variant);
        $order = Order::create([
            'customer_email' => 'client@test.cg', 'customer_name' => 'Client', 'customer_phone' => '+242060000000',
            'delivery_address_text' => 'Brazzaville', 'payment_method' => 'cash_on_delivery', 'payment_status' => 'pending',
            'subtotal_minor' => 2000, 'shipping_minor' => 1000, 'total_minor' => 3000, 'placed_at' => now(),
        ]);
        $order->forceFill(['stock_reserved_at' => now()])->save();
        OrderItem::create([
            'order_id' => $order->id, 'product_id' => $variant->product_id, 'variant_id' => $variant->id,
            'sku' => $variant->sku, 'title' => 'Savon', 'quantity' => 2, 'unit_price_minor' => 1000, 'line_total_minor' => 2000,
        ]);

        $order->releaseStock();

        $this->assertSame(2, $variant->fresh()->stock);
        $this->assertSame(StockAlert::READY, $alert->fresh()->status);
    }

    public function test_automatic_sending_through_whatsapp_cloud_api(): void
    {
        $this->configureApi();
        Http::fake(['graph.facebook.com/*' => Http::response(['messages' => [['id' => 'wamid.X']]])]);
        $variant = $this->variant('savon', stock: 0);
        $alert = $this->alert($variant);

        $variant->update(['stock' => 2]);

        $alert->refresh();
        $this->assertSame(StockAlert::NOTIFIED, $alert->status);
        $this->assertSame(StockAlert::VIA_API, $alert->notified_via);
        Http::assertSent(function (HttpRequest $request) {
            $template = $request['template'];

            return $request->url() === 'https://graph.facebook.com/v23.0/123456/messages'
                && $request->hasHeader('Authorization', 'Bearer secret-token')
                && $request['to'] === '242069937491'
                && $template['name'] === 'retour_en_stock'
                && $template['language']['code'] === 'fr'
                && $template['components'][0]['parameters'][0]['text'] === 'Produit savon'
                && $template['components'][0]['parameters'][1]['text'] === url('/produits/savon');
        });
    }

    public function test_failed_automatic_sending_keeps_the_alert_for_manual_sending(): void
    {
        $this->configureApi();
        Queue::fake();
        Http::fake(['graph.facebook.com/*' => Http::response(['error' => ['message' => 'Template not approved']], 400)]);
        $variant = $this->variant('savon', stock: 0);
        $alert = $this->alert($variant);

        $variant->update(['stock' => 2]);
        Queue::assertPushed(SendStockAlertJob::class, fn (SendStockAlertJob $job) => $job->alertId === $alert->id);

        try {
            app(StockAlertService::class)->sendAutomatically($alert->fresh());
            $this->fail('Exception attendue');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('Template not approved', $e->getMessage());
        }

        $alert->refresh();
        $this->assertSame(StockAlert::READY, $alert->status);
        $this->assertSame(1, $alert->attempts);
        $this->assertStringContainsString('Template not approved', (string) $alert->last_error);
    }

    // --- Admin ---------------------------------------------------------------------------------

    public function test_admin_sends_the_alert_from_the_shop_whatsapp(): void
    {
        $variant = $this->variant('savon', stock: 0);
        $alert = $this->alert($variant);
        $variant->update(['stock' => 2]);
        $admin = User::factory()->create(['role' => 'admin']);

        $this->actingAs($admin)->get('/admin/stock-alerts')->assertOk()
            ->assertSee('Produit savon')
            ->assertSee('+242 06 993 74 91')
            ->assertSee('Envoyer sur WhatsApp');

        $response = $this->actingAs($admin)->post("/admin/stock-alerts/{$alert->id}/send");

        $location = (string) $response->headers->get('Location');
        $this->assertStringStartsWith('https://wa.me/242069937491?text=', $location);
        $text = rawurldecode(substr($location, strlen('https://wa.me/242069937491?text=')));
        $this->assertStringContainsString('« Produit savon » est de nouveau disponible', $text);
        $this->assertStringContainsString(url('/produits/savon'), $text);

        $alert->refresh();
        $this->assertSame(StockAlert::NOTIFIED, $alert->status);
        $this->assertSame(StockAlert::VIA_MANUAL, $alert->notified_via);
    }

    public function test_alerts_page_is_restricted_to_roles_seeing_customer_data(): void
    {
        $alert = $this->alert($this->variant('savon', stock: 0));

        $this->actingAs(User::factory()->create(['role' => 'analyst']))->get('/admin/stock-alerts')->assertForbidden();
        $this->actingAs(User::factory()->create(['role' => 'catalog-editor']))->post("/admin/stock-alerts/{$alert->id}/send")->assertForbidden();
        $this->actingAs(User::factory()->create(['role' => 'order-manager']))->get('/admin/stock-alerts?status=pending')
            ->assertOk()->assertSee('Produits les plus attendus');
    }

    public function test_sweep_releases_missed_restocks_and_purges_old_notified_alerts(): void
    {
        $variant = $this->variant('savon', stock: 0);
        $alert = $this->alert($variant);
        // Stock remis par une requête directe : aucun événement de modèle.
        Variant::query()->whereKey($variant->id)->update(['stock' => 3]);
        $old = StockAlert::create([
            'variant_id' => $variant->id, 'phone' => '242050000000', 'status' => StockAlert::NOTIFIED,
            'notified_at' => now()->subDays(StockAlertService::RETENTION_DAYS + 1), 'notified_via' => StockAlert::VIA_MANUAL,
        ]);

        $this->artisan('stock-alerts:sweep')->assertSuccessful();

        $this->assertSame(StockAlert::READY, $alert->fresh()->status);
        $this->assertNull($old->fresh());
    }

    // --- Outils --------------------------------------------------------------------------------

    private function configureApi(): void
    {
        config([
            'services.whatsapp_cloud.token' => 'secret-token',
            'services.whatsapp_cloud.phone_number_id' => '123456',
            'services.whatsapp_cloud.stock_alert_template' => 'retour_en_stock',
            'services.whatsapp_cloud.language' => 'fr',
            'services.whatsapp_cloud.api_version' => 'v23.0',
        ]);
    }

    private function alert(Variant $variant, string $phone = '242069937491'): StockAlert
    {
        return app(StockAlertService::class)->subscribe($variant, $phone);
    }

    private function variant(string $slug, ?int $stock): Variant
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
            'price_minor' => 2500,
            'currency_code' => 'XAF',
            'is_default' => true,
            'status' => 'active',
            'stock' => $stock,
        ]);
    }
}
