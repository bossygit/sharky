<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Catalog\Domain\Models\Brand;
use App\Modules\Catalog\Domain\Models\Product;
use App\Modules\Catalog\Domain\Models\Variant;
use App\Modules\Commerce\Application\CartService;
use App\Modules\Commerce\Domain\Models\CustomerOtp;
use App\Modules\Commerce\Domain\Models\Order;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/**
 * ORD-01 (stock, prix, disponibilité revérifiés à la commande — stock décompté à la commande)
 * et DATA-01/02 (unicités et stock non suivi).
 */
class CheckoutIntegrityTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        // Formulaire de commande du site : remplacé en production par la commande WhatsApp, mais
        // conservé (et donc testé) pour le jour où le paiement sur le site sera ouvert.
        config(['commerce.whatsapp.enabled' => false]);
    }

    public function test_stock_is_reserved_when_the_order_is_placed(): void
    {
        $variant = $this->variant(stock: 5, price: 10000);
        $this->addToCart($variant, 2);

        $this->checkout()->assertRedirect();

        $order = Order::firstOrFail();
        $this->assertSame(3, $variant->fresh()->stock);
        $this->assertNotNull($order->stock_reserved_at);
        $this->assertDatabaseHas('order_status_history', ['order_id' => $order->id, 'source' => 'checkout', 'from_status' => null]);
    }

    public function test_untracked_stock_stays_untracked(): void
    {
        $variant = $this->variant(stock: null, price: 10000);
        $this->addToCart($variant, 4);

        $this->checkout()->assertRedirect();

        $this->assertNull($variant->fresh()->stock);
        $this->assertSame(1, Order::count());
    }

    public function test_stock_sold_out_after_adding_to_cart_blocks_the_order(): void
    {
        $variant = $this->variant(stock: 2, price: 10000);
        $this->addToCart($variant, 2);
        $variant->update(['stock' => 1]); // un autre client a acheté entre-temps

        $this->checkout()->assertSessionHas('error');

        $this->assertSame(0, Order::count());
        $this->assertSame(1, $variant->fresh()->stock);
    }

    public function test_price_change_does_not_burn_the_otp_code(): void
    {
        $variant = $this->variant(stock: 10, price: 10000);
        $this->addToCart($variant, 1);
        $variant->update(['price_minor' => 12000]);

        $this->checkout()->assertSessionHas('error');

        $this->assertSame(1, CustomerOtp::whereNull('consumed_at')->count(), 'le client garde son code pour valider au nouveau prix');
    }

    public function test_price_change_blocks_the_order_and_refreshes_the_cart(): void
    {
        $variant = $this->variant(stock: 10, price: 10000);
        $this->addToCart($variant, 1);
        $variant->update(['price_minor' => 12000]);

        $this->checkout()->assertSessionHas('error');
        $this->assertSame(0, Order::count());
        $this->assertSame(12000, app(CartService::class)->items()[$variant->id]['price_minor']);

        // Seconde tentative, au nouveau prix affiché : acceptée.
        $this->checkout()->assertRedirect();
        $order = Order::firstOrFail();
        $this->assertSame(12000, $order->subtotal_minor);
        $this->assertSame(12000, $order->items->first()->unit_price_minor);
    }

    public function test_archived_product_or_inactive_variant_cannot_be_ordered(): void
    {
        $variant = $this->variant(stock: 10, price: 10000);
        $this->addToCart($variant, 1);
        $variant->product->update(['status' => 'archived']);

        $this->checkout()->assertSessionHas('error');
        $this->assertSame(0, Order::count());

        $variant->product->update(['status' => 'published']);
        $variant->update(['status' => 'inactive']);

        $this->checkout()->assertSessionHas('error');
        $this->assertSame(0, Order::count());
    }

    // ─── DATA-01 / DATA-02 ────────────────────────────────────────────────

    public function test_duplicate_sku_is_a_validation_error_not_a_server_error(): void
    {
        $this->variant(stock: 1, price: 1000, sku: 'VIN-001');
        $admin = User::factory()->create(['role' => 'admin']);

        $this->actingAs($admin)
            ->post(route('admin.products.store'), ['title' => 'Autre vin', 'price_minor' => 1000, 'sku' => 'VIN-001'])
            ->assertSessionHasErrors('sku');
    }

    public function test_product_can_keep_its_own_sku_on_update(): void
    {
        $variant = $this->variant(stock: 1, price: 1000, sku: 'VIN-002');
        $admin = User::factory()->create(['role' => 'admin']);

        $this->actingAs($admin)
            ->put(route('admin.products.update', $variant->product), ['title' => 'Vin modifié', 'price_minor' => 1500, 'sku' => 'VIN-002'])
            ->assertSessionHasNoErrors();
    }

    public function test_new_product_slug_skips_soft_deleted_products(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $this->actingAs($admin)->post(route('admin.products.store'), ['title' => 'Château Test', 'price_minor' => 1000]);
        Product::firstOrFail()->delete();

        $this->actingAs($admin)
            ->post(route('admin.products.store'), ['title' => 'Château Test', 'price_minor' => 1000])
            ->assertSessionHasNoErrors();

        $this->assertSame('chateau-test-2', Product::query()->latest('id')->value('slug'));
    }

    public function test_brand_slug_skips_soft_deleted_brands(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        Brand::create(['name' => 'Maison X', 'slug' => 'maison-x'])->delete();

        $this->actingAs($admin)->post(route('admin.brands.store'), ['name' => 'Maison X'])->assertRedirect();

        $this->assertSame('maison-x-2', Brand::query()->latest('id')->value('slug'));
    }

    public function test_clearing_the_stock_field_keeps_stock_untracked(): void
    {
        $variant = $this->variant(stock: 7, price: 1000);
        $admin = User::factory()->create(['role' => 'admin']);
        $variant->update(['stock' => null]);

        $this->actingAs($admin)
            ->put(route('admin.products.update', $variant->product), ['title' => 'Vin', 'price_minor' => 1000, 'stock' => ''])
            ->assertSessionHasNoErrors();

        $this->assertNull($variant->fresh()->stock, 'un champ vide ne doit pas mettre le produit en rupture (0)');
    }

    private function variant(?int $stock, int $price, ?string $sku = null): Variant
    {
        $slug = 'vin-'.uniqid();
        $product = Product::create([
            'origin' => 'backoffice', 'canonical_path' => '/produits/'.$slug, 'slug' => $slug,
            'title' => 'Vin '.$slug, 'status' => 'published', 'published_at' => now(),
        ]);

        return Variant::create([
            'product_id' => $product->id, 'sku' => $sku ?? 'SKU-'.uniqid(), 'price_minor' => $price,
            'currency_code' => 'XAF', 'is_default' => true, 'status' => 'active', 'stock' => $stock,
        ]);
    }

    private function addToCart(Variant $variant, int $quantity): void
    {
        $this->post(route('cart.add'), ['variant_id' => $variant->id, 'quantity' => $quantity])
            ->assertRedirect(route('cart.show'));
    }

    private function checkout()
    {
        // Sur main, le checkout exige un code OTP valide (envoyé par email).
        CustomerOtp::query()->delete();
        CustomerOtp::create([
            'email' => 'client@test.cg',
            'code_hash' => Hash::make('123456'),
            'expires_at' => now()->addMinutes(10),
        ]);

        return $this->from(route('checkout.show'))->post(route('checkout.store'), [
            'customer_name' => 'Client',
            'customer_email' => 'client@test.cg',
            'otp_code' => '123456',
            'customer_phone' => '+242060000000',
            'delivery_address_text' => 'Brazzaville',
            'payment_method' => 'cash_on_delivery',
        ]);
    }
}
