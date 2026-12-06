<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Catalog\Domain\Models\Product;
use App\Modules\Catalog\Domain\Models\Variant;
use App\Modules\Commerce\Domain\Models\Order;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * SEC-01 : le checkout invité ne doit jamais ouvrir de session ni modifier
 * un compte existant à partir d'un simple email saisi dans un formulaire public.
 */
class CheckoutAccountSafetyTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
    }

    public function test_checkout_with_admin_email_does_not_authenticate_as_admin(): void
    {
        $admin = User::factory()->create(['email' => 'boss@nasande.test', 'role' => 'admin', 'name' => 'Boss']);

        $this->placeOrder('boss@nasande.test', 'Attaquant');

        $this->assertGuest();
        $this->get('/admin')->assertRedirect(route('admin.login'));
        $this->assertSame('Boss', $admin->fresh()->name, 'le nom du compte ne doit pas être écrasé');

        $order = Order::firstOrFail();
        $this->assertNull($order->user_id, 'une commande publique ne doit pas être rattachée à un compte privilégié');
        $this->assertSame('boss@nasande.test', $order->customer_email);
    }

    public function test_checkout_with_catalog_editor_email_is_not_linked_to_that_account(): void
    {
        User::factory()->create(['email' => 'editor@nasande.test', 'role' => 'catalog-editor']);

        $this->placeOrder('editor@nasande.test', 'Quelqu’un');

        $this->assertGuest();
        $this->assertNull(Order::firstOrFail()->user_id);
    }

    public function test_checkout_with_existing_customer_email_links_order_without_login_or_rename(): void
    {
        $customer = User::factory()->create(['email' => 'client@nasande.test', 'role' => 'customer', 'name' => 'Vrai Client']);

        $this->placeOrder('Client@Nasande.test', 'Usurpateur');

        $this->assertGuest();
        $this->assertSame('Vrai Client', $customer->fresh()->name);
        $this->assertSame($customer->id, Order::firstOrFail()->user_id);
    }

    public function test_checkout_with_new_email_creates_customer_account_without_login(): void
    {
        $this->placeOrder('nouveau@nasande.test', 'Nouveau Client');

        $this->assertGuest();
        $user = User::where('email', 'nouveau@nasande.test')->firstOrFail();
        $this->assertSame('customer', $user->role);
        $this->assertSame($user->id, Order::firstOrFail()->user_id);
    }

    private function placeOrder(string $email, string $name): void
    {
        $product = Product::create([
            'uuid' => (string) Str::uuid(),
            'origin' => 'backoffice',
            'canonical_path' => '/produits/securite-checkout',
            'slug' => 'securite-checkout',
            'title' => 'Produit sécurité checkout',
            'status' => 'published',
            'published_at' => now(),
        ]);

        $variant = Variant::create([
            'product_id' => $product->id,
            'sku' => 'SEC-CHK-1',
            'price_minor' => 1000,
            'currency_code' => 'XAF',
            'is_default' => true,
            'status' => 'active',
        ]);

        $this->post(route('cart.add'), ['variant_id' => $variant->id])->assertRedirect(route('cart.show'));

        $this->post(route('checkout.store'), [
            'customer_name' => $name,
            'customer_email' => $email,
            'customer_phone' => '+242060000000',
            'delivery_address_text' => 'Moungali, Brazzaville',
            'payment_method' => 'cash_on_delivery',
        ])->assertRedirect();

        $this->assertNotNull(Order::first(), 'la commande doit être créée');
    }
}
