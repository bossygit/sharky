<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Catalog\Domain\Models\Product;
use App\Modules\Catalog\Domain\Models\Variant;
use App\Modules\Commerce\Application\WhatsAppOrderMessage;
use App\Modules\Commerce\Application\WhatsAppOrderService;
use App\Modules\Commerce\Domain\Models\CustomerOtp;
use App\Modules\Commerce\Domain\Models\Order;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Commande par WhatsApp : bouton sur la fiche produit et dans le panier, commande enregistrée
 * (trace dans l'admin) puis envoyée par le client sur WhatsApp, stock décompté à la confirmation.
 */
class WhatsAppOrderTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['commerce.whatsapp.enabled' => true, 'commerce.whatsapp.number' => '242069937491']);
    }

    // --- Parcours client -------------------------------------------------------------------

    public function test_product_page_offers_whatsapp_next_to_add_to_cart(): void
    {
        $this->product('savon', 3900);

        $this->get('/produits/savon')->assertOk()
            ->assertSee('Ajouter au panier')
            ->assertSee('Commander sur WhatsApp')
            ->assertSee('formaction="'.route('whatsapp.order.product').'"', false);
    }

    public function test_mobile_buy_bar_is_only_present_when_the_product_can_be_ordered(): void
    {
        $this->product('savon', 3900);
        $this->product('rupture', 3900, stock: 0);

        $this->get('/produits/savon')->assertOk()
            ->assertSee('<body class="has-buy-bar">', false)
            ->assertSee('<div class="buy-bar">', false);
        $this->get('/produits/rupture')->assertOk()
            ->assertDontSee('<body class="has-buy-bar">', false)
            ->assertDontSee('<div class="buy-bar">', false);
    }

    public function test_without_whatsapp_mode_the_product_page_and_cart_keep_the_site_checkout(): void
    {
        config(['commerce.whatsapp.enabled' => false]);
        $variant = $this->product('savon', 3900);

        $this->get('/produits/savon')->assertOk()->assertSee('Ajouter au panier')->assertDontSee('Commander sur WhatsApp');
        $this->post(route('cart.add'), ['variant_id' => $variant->id, 'quantity' => 1]);
        $this->get(route('cart.show'))->assertSee('Passer commande')->assertDontSee('Commander sur WhatsApp');
        $this->post(route('whatsapp.order.product'), ['variant_id' => $variant->id])->assertNotFound();
    }

    public function test_ordering_from_the_product_page_records_a_pending_whatsapp_order_without_touching_stock(): void
    {
        $savon = $this->product('savon', 3900, stock: 10);
        $autre = $this->product('autre', 2000);
        $this->post(route('cart.add'), ['variant_id' => $autre->id, 'quantity' => 1]);

        $response = $this->post(route('whatsapp.order.product'), ['variant_id' => $savon->id, 'quantity' => 2]);

        $order = Order::with('items')->sole();
        $response->assertRedirect(route('order.show', $order->uuid));
        $this->assertSame(Order::CHANNEL_WHATSAPP, $order->channel);
        $this->assertSame('pending', $order->status);
        $this->assertSame('whatsapp', $order->payment_method);
        $this->assertSame('pending', $order->payment_status);
        $this->assertNull($order->customer_name);
        $this->assertSame(7800, $order->subtotal_minor);
        $this->assertSame(1000, $order->shipping_minor);
        $this->assertSame(8800, $order->total_minor);
        $this->assertCount(1, $order->items);
        $this->assertSame(2, $order->items[0]->quantity);
        $this->assertNull($order->stock_reserved_at);
        $this->assertSame(10, $savon->fresh()->stock, 'le stock attend la confirmation de la boutique');
        $this->assertSame('whatsapp', $order->statusHistory()->sole()->source);
        $this->get(route('cart.show'))->assertSee('Produit autre', false); // panier inchangé
    }

    public function test_order_page_asks_to_send_the_order_on_whatsapp(): void
    {
        $variant = $this->product('savon', 3900);
        $this->post(route('whatsapp.order.product'), ['variant_id' => $variant->id]);
        $order = Order::sole();

        $this->get(route('order.show', $order->uuid))->assertOk()
            ->assertSee('Dernière étape : envoyez votre commande sur WhatsApp')
            ->assertSee($order->order_number)
            ->assertSee('href="'.route('order.whatsapp', $order->uuid).'"', false)
            ->assertSee('4 900 XAF')
            ->assertSee('<meta name="robots" content="noindex, nofollow">', false)
            ->assertDontSee('Un email de confirmation');
    }

    public function test_ordering_from_the_cart_takes_every_line_and_empties_the_cart(): void
    {
        $a = $this->product('savon', 3900, stock: 5);
        $b = $this->product('creme', 2500);
        $this->post(route('cart.add'), ['variant_id' => $a->id, 'quantity' => 2]);
        $this->post(route('cart.add'), ['variant_id' => $b->id, 'quantity' => 1]);

        $this->get(route('cart.show'))->assertSee('Commander sur WhatsApp')->assertDontSee('Passer commande');
        $response = $this->post(route('whatsapp.order.cart'));

        $order = Order::with('items')->sole();
        $response->assertRedirect(route('order.show', $order->uuid));
        $this->assertSame(2, $order->items->count());
        $this->assertSame(3900 * 2 + 2500 + 1000, $order->total_minor);
        $this->get(route('cart.show'))->assertSee('Votre panier est vide');
    }

    public function test_empty_cart_unavailable_product_or_missing_stock_create_no_order(): void
    {
        $this->post(route('whatsapp.order.cart'))->assertRedirect(route('cart.show'));

        $retire = $this->product('retire', 1000);
        $retire->product->update(['status' => 'draft']);
        $this->from('/produits/retire')->post(route('whatsapp.order.product'), ['variant_id' => $retire->id])
            ->assertRedirect('/produits/retire')->assertSessionHas('error', '« Produit retire » n\'est plus disponible.');

        $rare = $this->product('rare', 1000, stock: 1);
        $this->from('/produits/rare')->post(route('whatsapp.order.product'), ['variant_id' => $rare->id, 'quantity' => 3])
            ->assertSessionHas('error', 'Stock insuffisant pour « Produit rare » (1 disponible(s)).');

        $this->post(route('whatsapp.order.product'), ['variant_id' => $rare->id, 'quantity' => 100])->assertSessionHasErrors('quantity');

        $this->assertSame(0, Order::count());
    }

    public function test_send_link_opens_whatsapp_with_the_prefilled_order_and_notes_the_first_click(): void
    {
        $variant = $this->product('savon', 3900);
        $this->post(route('whatsapp.order.product'), ['variant_id' => $variant->id, 'quantity' => 2]);
        $order = Order::sole();

        $response = $this->get(route('order.whatsapp', $order->uuid));

        $location = (string) $response->headers->get('Location');
        $this->assertStringStartsWith('https://wa.me/242069937491?text=', $location);
        $text = rawurldecode(substr($location, strlen('https://wa.me/242069937491?text=')));
        $this->assertStringContainsString('Commande '.$order->order_number, $text);
        $this->assertStringContainsString('- Produit savon × 2 : 7 800 FCFA', $text);
        $this->assertStringContainsString('Livraison (Brazzaville) : 1 000 FCFA', $text);
        $this->assertStringContainsString('Total : 8 800 FCFA', $text);
        $this->assertStringContainsString('Quartier et adresse de livraison :', $text);
        $this->assertStringContainsString(route('order.show', $order->uuid), $text);

        $firstClick = $order->fresh()->whatsapp_opened_at;
        $this->assertNotNull($firstClick);
        $this->travel(5)->minutes();
        $this->get(route('order.whatsapp', $order->uuid))->assertRedirect();
        $this->assertTrue($firstClick->equalTo($order->fresh()->whatsapp_opened_at), 'seul le premier clic est noté');
    }

    public function test_send_link_only_exists_for_whatsapp_orders(): void
    {
        $siteOrder = Order::create([
            'channel' => Order::CHANNEL_SITE, 'customer_email' => 'a@b.cg', 'customer_name' => 'A', 'customer_phone' => '06',
            'delivery_address_text' => 'Moungali', 'status' => 'pending', 'payment_method' => 'cash_on_delivery',
            'payment_status' => 'pending', 'subtotal_minor' => 1000, 'shipping_minor' => 1500, 'total_minor' => 2500,
        ]);

        $this->get(route('order.whatsapp', $siteOrder->uuid))->assertNotFound();
        $this->get(route('order.whatsapp', (string) Str::uuid()))->assertNotFound();
    }

    public function test_site_checkout_sends_back_to_the_cart_in_whatsapp_mode(): void
    {
        Mail::fake();
        $variant = $this->product('savon', 3900);
        $this->post(route('cart.add'), ['variant_id' => $variant->id]);

        $this->get(route('checkout.show'))->assertRedirect(route('cart.show'))
            ->assertSessionHas('error', 'Les commandes se passent sur WhatsApp : utilisez le bouton « Commander sur WhatsApp ».');
        $this->post(route('checkout.otp'), ['email' => 'client@test.cg'])->assertRedirect(route('cart.show'));
        $this->post(route('checkout.store'), [])->assertRedirect(route('cart.show'));

        $this->assertSame(0, CustomerOtp::count());
        $this->assertSame(0, Order::count());
        Mail::assertNothingSent();
    }

    public function test_whatsapp_number_is_reduced_to_digits(): void
    {
        config(['commerce.whatsapp.number' => '+242 06 993 74 91']);

        $this->assertSame('242069937491', (new WhatsAppOrderMessage)->number());
    }

    // --- Admin -------------------------------------------------------------------------------

    public function test_confirming_the_order_in_admin_reserves_stock_once(): void
    {
        $tracked = $this->product('savon', 3900, stock: 5);
        $untracked = $this->product('libre', 1000, stock: null);
        $order = $this->whatsAppOrder([$tracked->id => 2, $untracked->id => 1]);
        $admin = User::factory()->create(['role' => 'admin']);

        $this->actingAs($admin)->post(route('admin.orders.status', $order), ['status' => 'preparing'])->assertSessionHas('success');

        $this->assertSame(3, $tracked->fresh()->stock);
        $this->assertNull($untracked->fresh()->stock);
        $this->assertNotNull($order->fresh()->stock_reserved_at);

        $this->actingAs($admin)->post(route('admin.orders.status', $order), ['status' => 'out_for_delivery']);
        $this->assertSame(3, $tracked->fresh()->stock, 'pas de second décompte');
    }

    public function test_confirmation_is_refused_when_stock_no_longer_suffices(): void
    {
        $variant = $this->product('savon', 3900, stock: 5);
        $order = $this->whatsAppOrder([$variant->id => 4]);
        $variant->update(['stock' => 2]); // vendu entre-temps

        $this->actingAs(User::factory()->create(['role' => 'admin']))
            ->post(route('admin.orders.status', $order), ['status' => 'preparing'])
            ->assertSessionHas('error', 'Stock insuffisant pour « Produit savon » : 2 disponible(s), 4 commandé(s). Ajustez le stock ou annulez la commande.');

        $this->assertSame('pending', $order->fresh()->status);
        $this->assertNull($order->fresh()->stock_reserved_at);
        $this->assertSame(2, $variant->fresh()->stock);
    }

    public function test_cancelling_restores_stock_only_if_it_was_reserved(): void
    {
        $variant = $this->product('savon', 3900, stock: 5);
        $admin = User::factory()->create(['role' => 'admin']);

        $abandoned = $this->whatsAppOrder([$variant->id => 2]);
        $this->actingAs($admin)->post(route('admin.orders.status', $abandoned), ['status' => 'cancelled']);
        $this->assertSame(5, $variant->fresh()->stock, 'rien n\'avait été décompté');

        $confirmed = $this->whatsAppOrder([$variant->id => 2]);
        $this->actingAs($admin)->post(route('admin.orders.status', $confirmed), ['status' => 'preparing']);
        $this->assertSame(3, $variant->fresh()->stock);
        $this->actingAs($admin)->post(route('admin.orders.status', $confirmed), ['status' => 'cancelled']);
        $this->assertSame(5, $variant->fresh()->stock);
    }

    public function test_payment_confirmation_needs_no_transaction_id_and_reserves_stock(): void
    {
        $variant = $this->product('savon', 3900, stock: 5);
        $order = $this->whatsAppOrder([$variant->id => 1]);

        $this->actingAs(User::factory()->create(['role' => 'admin']))
            ->post(route('admin.orders.payment.confirm', $order), ['amount_received_minor' => $order->total_minor])
            ->assertSessionHas('success');

        $order->refresh();
        $this->assertSame('paid', $order->payment_status);
        $this->assertSame('paid', $order->status);
        $this->assertSame(4, $variant->fresh()->stock);
    }

    public function test_admin_list_and_detail_show_a_whatsapp_order_without_customer_details(): void
    {
        $variant = $this->product('savon', 3900);
        $order = $this->whatsAppOrder([$variant->id => 1]);
        $admin = User::factory()->create(['role' => 'admin']);

        $this->actingAs($admin)->get(route('admin.orders.index'))->assertOk()
            ->assertSee($order->order_number)->assertSee('WhatsApp')->assertSee('coordonnées à compléter')
            ->assertSee('À convenir sur WhatsApp');
        $this->actingAs($admin)->get(route('admin.orders.show', $order))->assertOk()
            ->assertSee('Coordonnées à compléter (voir la conversation WhatsApp)')
            ->assertSee("le client n'a pas encore ouvert WhatsApp", false)
            ->assertSee('pas encore décompté')
            ->assertSee('Enregistrer les coordonnées');
    }

    public function test_order_manager_can_fill_in_customer_details_from_the_conversation(): void
    {
        $order = $this->whatsAppOrder([$this->product('savon', 3900)->id => 1]);
        $manager = User::factory()->create(['role' => 'order-manager']);

        $this->actingAs($manager)->post(route('admin.orders.customer', $order), [
            'customer_name' => ' Mireille K. ',
            'customer_phone' => '+242 06 000 00 00',
            'delivery_address_text' => 'Moungali, rue Mbaka',
            'customer_email' => '',
        ])->assertSessionHas('success');

        $order->refresh();
        $this->assertSame('Mireille K.', $order->customer_name);
        $this->assertSame('+242 06 000 00 00', $order->customer_phone);
        $this->assertSame('Moungali, rue Mbaka', $order->delivery_address_text);
        $this->assertNull($order->customer_email);
        $this->assertStringContainsString('Coordonnées client mises à jour', (string) $order->statusHistory->last()?->note);
    }

    public function test_customer_details_form_is_reserved_to_order_managers_and_whatsapp_orders(): void
    {
        $order = $this->whatsAppOrder([$this->product('savon', 3900)->id => 1]);
        $this->actingAs(User::factory()->create(['role' => 'analyst']))
            ->post(route('admin.orders.customer', $order), ['customer_name' => 'X'])->assertForbidden();

        $siteOrder = Order::create([
            'channel' => Order::CHANNEL_SITE, 'customer_email' => 'a@b.cg', 'customer_name' => 'A', 'customer_phone' => '06',
            'delivery_address_text' => 'Moungali', 'status' => 'pending', 'payment_method' => 'cash_on_delivery',
            'payment_status' => 'pending', 'subtotal_minor' => 1000, 'shipping_minor' => 1500, 'total_minor' => 2500,
        ]);
        $this->actingAs(User::factory()->create(['role' => 'admin']))
            ->post(route('admin.orders.customer', $siteOrder), ['customer_name' => 'X'])->assertNotFound();

        $this->assertNull($order->fresh()->customer_name);
    }

    // --- Outils ------------------------------------------------------------------------------

    private function product(string $slug, int $price, ?int $stock = 50): Variant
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

    /** @param  array<int, int>  $quantities */
    private function whatsAppOrder(array $quantities): Order
    {
        return app(WhatsAppOrderService::class)->place($quantities);
    }
}
