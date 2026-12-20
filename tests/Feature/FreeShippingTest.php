<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Catalog\Domain\Models\Product;
use App\Modules\Catalog\Domain\Models\Variant;
use App\Modules\Commerce\Application\WhatsAppOrderMessage;
use App\Modules\Commerce\Application\WhatsAppOrderService;
use App\Modules\Commerce\Domain\Models\CommerceSetting;
use App\Modules\Commerce\Domain\Models\Order;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

/** Livraison à 1 000 XAF, offerte dès 20 000 XAF de produits (décision du 20/12/2026). */
class FreeShippingTest extends TestCase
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

    public function test_migration_sets_the_fee_and_the_threshold(): void
    {
        $this->assertSame(1000, CommerceSetting::shippingFeeMinor());
        $this->assertSame(20000, CommerceSetting::freeShippingThresholdMinor());
        $this->assertSame(1000, CommerceSetting::shippingFeeForSubtotal(19999));
        $this->assertSame(0, CommerceSetting::shippingFeeForSubtotal(20000));

        CommerceSetting::setValue('free_shipping_threshold_minor', 0);
        $this->assertSame(1000, CommerceSetting::shippingFeeForSubtotal(500000), '0 : jamais offerte');
    }

    public function test_without_threshold_the_cart_shows_no_progress_bar(): void
    {
        CommerceSetting::setValue('free_shipping_threshold_minor', 0);
        $variant = $this->variant('creme', 5000);
        $this->post(route('cart.add'), ['variant_id' => $variant->id, 'quantity' => 1]);

        $this->get(route('cart.show'))->assertOk()->assertDontSee('role="progressbar"', false);
    }

    public function test_below_the_threshold_delivery_is_charged_and_the_cart_says_how_much_is_missing(): void
    {
        $variant = $this->variant('creme', 5000);
        $this->post(route('cart.add'), ['variant_id' => $variant->id, 'quantity' => 1]);

        $this->get(route('cart.show'))->assertOk()
            ->assertSee('<strong>1 000 XAF</strong>', false)
            ->assertSee('Total : <strong>6 000 XAF</strong>', false)
            ->assertSee('Plus que <strong>15 000 XAF</strong> pour profiter de la livraison offerte', false)
            ->assertSee('style="--p: 25%"', false)
            ->assertSee('aria-valuenow="5000"', false);
        $this->get(route('cart.drawer'))->assertOk()
            ->assertSee('Plus que <strong>15 000 XAF</strong>', false)
            ->assertSee('class="ship-progress"', false);

        $order = app(WhatsAppOrderService::class)->place([$variant->id => 1]);
        $this->assertSame(1000, $order->shipping_minor);
        $this->assertSame(6000, $order->total_minor);
        $this->assertStringContainsString("Livraison (Brazzaville) : 1 000 FCFA\nTotal : 6 000 FCFA", app(WhatsAppOrderMessage::class)->text($order));
    }

    public function test_from_the_threshold_delivery_is_free_in_the_cart_the_order_and_the_whatsapp_message(): void
    {
        $variant = $this->variant('creme', 5000);
        $this->post(route('cart.add'), ['variant_id' => $variant->id, 'quantity' => 4]);

        $this->get(route('cart.show'))->assertOk()
            ->assertSee('Livraison (Brazzaville) : <strong>Offerte</strong>', false)
            ->assertSee('Total : <strong>20 000 XAF</strong>', false)
            ->assertSee('la livraison vous est <strong>offerte</strong>', false)
            ->assertSee('class="ship-progress is-free" style="--p: 100%"', false)
            ->assertDontSee('Plus que');

        $this->post(route('whatsapp.order.cart'));
        $order = Order::sole();
        $this->assertSame(0, $order->shipping_minor);
        $this->assertSame(20000, $order->total_minor);
        $this->assertStringContainsString("Livraison (Brazzaville) : offerte\nTotal : 20 000 FCFA", app(WhatsAppOrderMessage::class)->text($order));
        $this->get(route('order.show', $order->uuid))->assertOk()->assertSee('Livraison (Brazzaville) : offerte');
    }

    public function test_admin_can_change_the_fee_and_the_threshold(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);

        $this->actingAs($admin)->get(route('admin.commerce.settings'))->assertOk()
            ->assertSee('Livraison offerte à partir de (XAF)')
            ->assertSee('value="20000"', false);

        $this->actingAs($admin)->put(route('admin.commerce.settings.update'), [
            'shipping_fee_minor' => 1500,
            'free_shipping_threshold_minor' => 30000,
            'on_order_delay' => '2 à 5 jours',
        ])->assertSessionHas('success');

        $this->assertSame(1500, CommerceSetting::shippingFeeMinor());
        $this->assertSame(30000, CommerceSetting::freeShippingThresholdMinor());
    }

    private function variant(string $slug, int $price): Variant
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
            'stock' => 50,
        ]);
    }
}
