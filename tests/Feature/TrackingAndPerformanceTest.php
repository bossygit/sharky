<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Behavior\Domain\Models\BehaviorEvent;
use App\Modules\Behavior\Domain\Models\VisitorSession;
use App\Modules\Catalog\Domain\Models\Brand;
use App\Modules\Catalog\Domain\Models\Category;
use App\Modules\Catalog\Domain\Models\Product;
use App\Modules\Catalog\Domain\Models\Variant;
use App\Modules\Commerce\Domain\Models\CommerceSetting;
use App\Modules\Commerce\Domain\Models\Order;
use App\Modules\Demand\Domain\Models\DemandCluster;
use App\Modules\Demand\Domain\Models\DemandSignal;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * TRK-02 (tracking différé, marché ≠ pays, conservation, GA4) et PERF-01
 * (N+1 du tableau de demande, scoring d'urgence, paramètres mémorisés).
 */
class TrackingAndPerformanceTest extends TestCase
{
    use RefreshDatabase;

    public function test_page_view_stores_market_but_no_invented_country(): void
    {
        $this->get('/')->assertOk();

        $session = VisitorSession::firstOrFail();
        $this->assertSame('CG', $session->market);
        $this->assertNull($session->country, 'pays inconnu = NULL, pas « CG » par défaut');
        $this->assertSame(1, BehaviorEvent::where('type', 'page_view')->count());
    }

    public function test_country_comes_from_configured_cdn_header_only(): void
    {
        config(['behavior.geo.country_header' => 'CF-IPCountry']);

        $this->withHeader('CF-IPCountry', 'cd')->get('/')->assertOk();

        $this->assertSame('CD', VisitorSession::firstOrFail()->country);
    }

    public function test_country_header_is_ignored_when_not_configured(): void
    {
        $this->withHeader('CF-IPCountry', 'FR')->get('/')->assertOk();

        $this->assertNull(VisitorSession::firstOrFail()->country);
    }

    public function test_one_visitor_id_per_request_even_if_requested_twice(): void
    {
        // La recherche résout la session (journal) ET le middleware la trace : une seule session.
        $this->get('/recherche?q=merlot')->assertOk();

        $this->assertSame(1, VisitorSession::count());
    }

    public function test_ga4_is_not_loaded_on_order_pages(): void
    {
        config(['services.analytics.ga4_id' => 'G-TEST123']);
        $order = Order::create([
            'customer_email' => 'c@test.cg', 'customer_name' => 'C', 'customer_phone' => '1',
            'delivery_address_text' => 'x', 'payment_method' => 'cash_on_delivery',
            'subtotal_minor' => 1, 'shipping_minor' => 0, 'total_minor' => 1, 'placed_at' => now(),
        ]);

        $this->get('/')->assertSee('G-TEST123');
        $this->get(route('order.show', $order->uuid))->assertOk()->assertDontSee('googletagmanager');
    }

    public function test_prune_counts_without_deleting_then_deletes_only_old_tracking_rows(): void
    {
        config(['behavior.retention_days.behavior_events' => 30, 'behavior.retention_days.domain_events' => 30]);
        BehaviorEvent::create(['type' => 'page_view', 'occurred_at' => now()->subDays(40)]);
        BehaviorEvent::create(['type' => 'page_view', 'occurred_at' => now()->subDays(5)]);
        DB::table('domain_events')->insert([
            ['aggregate_type' => 'visitor_session', 'aggregate_id' => 'x', 'type' => 'page_view', 'payload' => '{}', 'occurred_at' => now()->subDays(40)],
            ['aggregate_type' => 'product', 'aggregate_id' => '1', 'type' => 'EnrichmentApproved', 'payload' => '{}', 'occurred_at' => now()->subDays(40)],
        ]);

        $this->artisan('behavior:prune')->assertSuccessful();
        $this->assertSame(2, BehaviorEvent::count(), 'sans --force : aucune suppression');

        $this->artisan('behavior:prune', ['--force' => true])->assertSuccessful();
        $this->assertSame(1, BehaviorEvent::count());
        $this->assertDatabaseHas('domain_events', ['aggregate_type' => 'product']); // l'historique métier est conservé
        $this->assertDatabaseMissing('domain_events', ['aggregate_type' => 'visitor_session']);
    }

    public function test_urgency_score_uses_rank_not_alphabetical_order(): void
    {
        $cluster = DemandCluster::create(['label' => 'test']);
        DemandSignal::create(['keyword' => 'a', 'cluster_id' => $cluster->id, 'urgency' => 'high', 'frequency_7d' => 3]);
        DemandSignal::create(['keyword' => 'b', 'cluster_id' => $cluster->id, 'urgency' => 'low', 'frequency_7d' => 2]);

        // Avant correctif : max('urgency') = 'low' (ordre alphabétique) → score 1.
        $this->assertSame(3, $cluster->urgencyScore());
        $this->assertSame(5, $cluster->frequency7d());
    }

    public function test_demand_dashboard_query_count_does_not_grow_with_clusters(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $this->seedClusters(3);
        $few = $this->countQueries(fn () => $this->actingAs($admin)->get(route('admin.demand.index'))->assertOk());

        $this->seedClusters(30, offset: 3);
        $many = $this->countQueries(fn () => $this->actingAs($admin)->get(route('admin.demand.index'))->assertOk());

        $this->assertSame($few, $many, 'le nombre de requêtes ne doit pas dépendre du nombre de clusters (N+1)');
    }

    public function test_commerce_settings_are_read_once_per_request_and_stay_consistent(): void
    {
        CommerceSetting::setValue('shipping_fee_minor', 2000);

        $queries = $this->countQueries(function () {
            CommerceSetting::shippingFeeMinor();
            CommerceSetting::shippingFeeMinor();
            CommerceSetting::getValue('storefront_contact');
            CommerceSetting::getValue('storefront_contact');
        });
        $this->assertLessThanOrEqual(1, $queries);

        CommerceSetting::setValue('shipping_fee_minor', 0);
        $this->assertSame(0, CommerceSetting::shippingFeeMinor());
    }

    public function test_product_grids_preload_variant_images_without_lazy_loading(): void
    {
        // Produits sans image propre : la vignette retombe sur l'image de la variante par
        // défaut (Product::primaryImage). Sans préchargement, une requête par produit (N+1),
        // signalée ici par preventLazyLoading (actif hors production).
        $category = Category::create(['name' => 'Champagnes', 'slug' => 'champagnes']);
        $brand = Brand::create(['name' => 'Ruinart', 'slug' => 'ruinart']);
        foreach (['Ruinart Blanc de Blancs', 'Ruinart Rosé'] as $title) {
            $product = Product::create([
                'origin' => 'backoffice', 'canonical_path' => '/produits/'.str($title)->slug(), 'slug' => str($title)->slug(),
                'title' => $title, 'brand_id' => $brand->id, 'status' => 'published', 'published_at' => now(), 'featured' => true,
            ]);
            $product->categories()->attach($category->id);
            Variant::create(['product_id' => $product->id, 'sku' => str($title)->slug()->upper(), 'price_minor' => 45000, 'currency_code' => 'XAF', 'is_default' => true, 'status' => 'active']);
        }

        foreach (['/', '/vins', '/vins?categorie=champagnes', '/vins/champagnes', '/product/champagnes', '/brand/ruinart', '/produits/ruinart-rose', '/recherche?q=ruinart'] as $url) {
            $this->get($url)->assertOk();
        }
    }

    private function seedClusters(int $count, int $offset = 0): void
    {
        for ($i = $offset; $i < $offset + $count; $i++) {
            $cluster = DemandCluster::create(['label' => "cluster {$i}"]);
            DemandSignal::create(['keyword' => "mot{$i}", 'cluster_id' => $cluster->id, 'urgency' => 'medium', 'frequency_7d' => $i + 1, 'status' => 'open']);
        }
    }

    private function countQueries(callable $callback): int
    {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $callback();
        $count = count(DB::getQueryLog());
        DB::disableQueryLog();

        return $count;
    }
}
