<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Catalog\Domain\Models\Product;
use App\Modules\Catalog\Domain\Models\Variant;
use App\Modules\Commerce\Domain\Models\CustomerOtp;
use App\Modules\Commerce\Domain\Models\Order;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Hotfix prod (origin/main) — voir AUDIT_TECHNIQUE.md SEC-05 et ADM-01.
 */
class ProdSecurityHotfixTest extends TestCase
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

    public function test_otp_is_locked_after_five_failed_attempts(): void
    {
        $this->fillCart();
        $this->issueOtp('client@test.cg', '123456');

        for ($i = 0; $i < 5; $i++) {
            $this->checkout('client@test.cg', '000000')->assertRedirect();
        }

        // Invalidé dès le 5e échec, sans attendre une 6e tentative.
        $this->assertSame(0, CustomerOtp::whereNull('consumed_at')->count());

        // Le bon code ne doit plus être accepté : l'OTP a été invalidé.
        $this->checkout('client@test.cg', '123456')->assertRedirect();

        $this->assertSame(0, Order::count());
        $this->assertSame(0, CustomerOtp::whereNull('consumed_at')->count());
    }

    public function test_valid_otp_checkout_does_not_open_a_session(): void
    {
        $this->fillCart();
        $this->issueOtp('client@test.cg', '123456');

        $this->checkout('client@test.cg', '123456')->assertRedirect();

        $this->assertGuest();
        $order = Order::firstOrFail();
        $this->assertSame(User::where('email', 'client@test.cg')->value('id'), $order->user_id);
    }

    public function test_otp_checkout_with_admin_email_never_grants_admin_session(): void
    {
        $admin = User::factory()->create(['email' => 'boss@test.cg', 'role' => 'admin', 'name' => 'Boss']);
        $this->fillCart();
        $this->issueOtp('boss@test.cg', '123456');

        $this->checkout('boss@test.cg', '123456', 'Autre Nom')->assertRedirect();

        $this->assertGuest();
        $this->get('/admin')->assertRedirect(route('admin.login'));
        $this->assertNull(Order::firstOrFail()->user_id);
        $this->assertSame('Boss', $admin->fresh()->name);
    }

    public function test_checkout_submission_is_rate_limited(): void
    {
        for ($i = 0; $i < 10; $i++) {
            $this->post(route('checkout.store'), []);
        }

        $this->post(route('checkout.store'), [])->assertStatus(429);
    }

    public function test_admin_product_search_works_on_non_postgres_databases(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $this->makeProduct('Lait de toilette Mustela', 'mustela-lait');

        $this->actingAs($admin)
            ->get(route('admin.products.index', ['q' => 'mustela']))
            ->assertOk()
            ->assertSee('Lait de toilette Mustela');
    }

    private function fillCart(): void
    {
        $product = $this->makeProduct('Produit hotfix', 'produit-hotfix');
        $variant = Variant::create([
            'product_id' => $product->id,
            'sku' => 'HOTFIX-1',
            'price_minor' => 1000,
            'currency_code' => 'XAF',
            'is_default' => true,
            'status' => 'active',
        ]);

        $this->post(route('cart.add'), ['variant_id' => $variant->id])->assertRedirect(route('cart.show'));
    }

    private function makeProduct(string $title, string $slug): Product
    {
        return Product::create([
            'uuid' => (string) Str::uuid(),
            'origin' => 'backoffice',
            'canonical_path' => '/produits/'.$slug,
            'slug' => $slug,
            'title' => $title,
            'status' => 'published',
            'published_at' => now(),
        ]);
    }

    private function issueOtp(string $email, string $code): void
    {
        CustomerOtp::create([
            'email' => $email,
            'code_hash' => Hash::make($code),
            'expires_at' => now()->addMinutes(10),
        ]);
    }

    private function checkout(string $email, string $code, string $name = 'Client Test')
    {
        return $this->from('/checkout')->post(route('checkout.store'), [
            'customer_name' => $name,
            'customer_email' => $email,
            'otp_code' => $code,
            'customer_phone' => '+242061234567',
            'delivery_address_text' => 'Poto-Poto, Brazzaville',
            'payment_method' => 'cash_on_delivery',
        ]);
    }
}
