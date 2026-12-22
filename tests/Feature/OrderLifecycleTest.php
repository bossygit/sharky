<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Catalog\Domain\Models\Product;
use App\Modules\Catalog\Domain\Models\Variant;
use App\Modules\Commerce\Domain\Exceptions\InvalidOrderTransition;
use App\Modules\Commerce\Domain\Models\Order;
use App\Modules\Commerce\Domain\Models\OrderItem;
use App\Modules\Commerce\Domain\Models\OrderPayment;
use App\Modules\Commerce\Domain\OrderStatus;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * PAY-03 : transitions d'état contrôlées, historique, restitution du stock,
 * confirmation manuelle des paiements avec preuve.
 */
class OrderLifecycleTest extends TestCase
{
    use RefreshDatabase;

    private User $manager;

    protected function setUp(): void
    {
        parent::setUp();
        $this->manager = User::factory()->create(['role' => 'order-manager', 'name' => 'Gestionnaire']);
    }

    public function test_allowed_transition_is_applied_and_recorded_with_actor(): void
    {
        $order = $this->order(['status' => 'pending', 'payment_method' => 'cash_on_delivery']);

        $this->actingAs($this->manager)
            ->post(route('admin.orders.status', $order), ['status' => 'preparing', 'note' => 'Client joint par téléphone'])
            ->assertSessionHas('success');

        $this->assertSame('preparing', $order->fresh()->status);
        $this->assertDatabaseHas('order_status_history', [
            'order_id' => $order->id,
            'from_status' => 'pending',
            'to_status' => 'preparing',
            'source' => 'admin',
            'actor_user_id' => $this->manager->id,
            'note' => 'Client joint par téléphone',
        ]);
    }

    public function test_forbidden_transition_is_refused(): void
    {
        $order = $this->order(['status' => 'delivered']);

        $this->actingAs($this->manager)
            ->post(route('admin.orders.status', $order), ['status' => 'pending'])
            ->assertSessionHas('error');

        $this->assertSame('delivered', $order->fresh()->status);
        $this->assertDatabaseCount('order_status_history', 0);
    }

    public function test_every_open_order_can_be_marked_delivered_from_the_form(): void
    {
        foreach (['pending', 'awaiting_payment', 'paid', 'preparing', 'out_for_delivery'] as $status) {
            $order = $this->order(['status' => $status]);

            $this->actingAs($this->manager)->get(route('admin.orders.show', $order))
                ->assertOk()
                ->assertSee('<option value="delivered">Livrée</option>', false);
            $this->post(route('admin.orders.status', $order), ['status' => 'delivered'])->assertSessionHas('success');

            $this->assertSame('delivered', $order->fresh()->status, $status);
        }
    }

    public function test_status_form_marks_delivered_and_paid_with_a_traced_confirmation(): void
    {
        $order = $this->order(['status' => 'pending']);

        $this->actingAs($this->manager)->get(route('admin.orders.show', $order))->assertSee('<option value="paid">payé', false);
        $this->post(route('admin.orders.status', $order), ['status' => 'delivered', 'payment_status' => 'paid'])
            ->assertSessionHas('success');

        $this->assertSame('delivered', $order->fresh()->status);
        $this->assertSame('paid', $order->fresh()->payment_status);
        $this->assertDatabaseHas('order_payments', [
            'order_id' => $order->id,
            'status' => 'paid',
            'amount_received_minor' => 6500,
            'confirmed_by_user_id' => $this->manager->id,
        ]);
    }

    public function test_status_form_requires_transaction_id_to_mark_mobile_money_paid(): void
    {
        $order = $this->order(['payment_method' => 'mtn_momo', 'status' => 'awaiting_payment']);

        $this->actingAs($this->manager)
            ->post(route('admin.orders.status', $order), ['status' => 'delivered', 'payment_status' => 'paid'])
            ->assertSessionHas('error');
        $this->assertSame('awaiting_payment', $order->fresh()->status, 'rien n\'est enregistré si le paiement est refusé');
        $this->assertSame('pending', $order->fresh()->payment_status);

        $this->post(route('admin.orders.status', $order), ['status' => 'delivered', 'payment_status' => 'paid', 'transaction_id' => 'TX-FORM'])
            ->assertSessionHas('success');
        $this->assertSame('delivered', $order->fresh()->status);
        $this->assertDatabaseHas('order_payments', ['order_id' => $order->id, 'provider_transaction_id' => 'TX-FORM']);
    }

    public function test_paid_option_is_hidden_once_paid_or_cancelled(): void
    {
        foreach ([['payment_status' => 'paid'], ['payment_status' => 'refunded'], ['status' => 'cancelled']] as $state) {
            $this->actingAs($this->manager)->get(route('admin.orders.show', $this->order($state + ['status' => 'paid'])))
                ->assertOk()
                ->assertDontSee('<option value="paid">payé', false);
        }
    }

    public function test_order_cannot_become_paid_without_payment(): void
    {
        $order = $this->order(['status' => 'awaiting_payment', 'payment_status' => 'pending']);

        $this->actingAs($this->manager)
            ->post(route('admin.orders.status', $order), ['status' => 'paid'])
            ->assertSessionHas('error');

        $this->assertSame('awaiting_payment', $order->fresh()->status);
    }

    public function test_mark_paid_is_idempotent_and_keeps_first_paid_at(): void
    {
        $order = $this->order(['status' => 'awaiting_payment']);

        $this->assertTrue($order->markPaid('webhook'));
        $firstPaidAt = $order->fresh()->paid_at;
        $this->travel(5)->minutes();
        $this->assertFalse($order->fresh()->markPaid('webhook'));

        $this->assertEquals($firstPaidAt, $order->fresh()->paid_at);
        $this->assertSame(1, $order->statusHistory()->where('to_payment_status', 'paid')->count());
    }

    public function test_payment_received_on_cancelled_order_keeps_it_cancelled(): void
    {
        $order = $this->order(['status' => 'cancelled']);

        $order->markPaid('webhook');

        $fresh = $order->fresh();
        $this->assertSame('cancelled', $fresh->status);
        $this->assertSame('paid', $fresh->payment_status);
        $this->assertStringContainsString('remboursement', (string) $fresh->statusHistory()->latest('id')->value('note'));
    }

    public function test_refunded_payment_cannot_be_marked_paid_again(): void
    {
        $order = $this->order(['status' => 'paid', 'payment_status' => 'refunded']);

        $this->expectException(InvalidOrderTransition::class);
        $order->markPaid('webhook');
    }

    public function test_cancellation_restores_reserved_stock_exactly_once(): void
    {
        $variant = $this->variant(stock: 3);
        $order = $this->order(['status' => 'pending', 'stock_reserved_at' => now()]);
        OrderItem::create([
            'order_id' => $order->id, 'product_id' => $variant->product_id, 'variant_id' => $variant->id,
            'sku' => $variant->sku, 'title' => 'Vin', 'quantity' => 2, 'unit_price_minor' => 1000, 'line_total_minor' => 2000,
        ]);

        $order->transitionTo(OrderStatus::Cancelled, 'admin');
        $order->fresh()->releaseStock();

        $this->assertSame(5, $variant->fresh()->stock);
        $this->assertNotNull($order->fresh()->stock_released_at);
    }

    public function test_orders_placed_before_stock_reservation_are_not_restocked(): void
    {
        $variant = $this->variant(stock: 3);
        $order = $this->order(['status' => 'pending']); // stock_reserved_at = NULL (commande ancienne)
        OrderItem::create([
            'order_id' => $order->id, 'product_id' => $variant->product_id, 'variant_id' => $variant->id,
            'sku' => $variant->sku, 'title' => 'Vin', 'quantity' => 2, 'unit_price_minor' => 1000, 'line_total_minor' => 2000,
        ]);

        $order->transitionTo(OrderStatus::Cancelled, 'admin');

        $this->assertSame(3, $variant->fresh()->stock);
    }

    // ─── Confirmation manuelle (décision métier : ID de transaction obligatoire en Mobile Money)

    public function test_mobile_money_confirmation_requires_transaction_id(): void
    {
        $order = $this->order(['payment_method' => 'mtn_momo', 'status' => 'awaiting_payment']);

        $this->actingAs($this->manager)
            ->post(route('admin.orders.payment.confirm', $order), ['amount_received_minor' => 6500])
            ->assertSessionHas('error');

        $this->assertSame('pending', $order->fresh()->payment_status);
    }

    public function test_confirmation_rejects_wrong_amount(): void
    {
        $order = $this->order(['payment_method' => 'mtn_momo', 'status' => 'awaiting_payment']);

        $this->actingAs($this->manager)
            ->post(route('admin.orders.payment.confirm', $order), ['transaction_id' => 'MP241204.1', 'amount_received_minor' => 6000])
            ->assertSessionHas('error');

        $this->assertSame('pending', $order->fresh()->payment_status);
    }

    public function test_valid_confirmation_marks_paid_with_traceability(): void
    {
        $order = $this->order(['payment_method' => 'airtel_money', 'status' => 'awaiting_payment']);
        $this->payment($order, 'airtel_money');

        $this->actingAs($this->manager)
            ->post(route('admin.orders.payment.confirm', $order), ['transaction_id' => 'CI241204.0001', 'amount_received_minor' => 6500])
            ->assertSessionHas('success');

        $fresh = $order->fresh();
        $this->assertSame('paid', $fresh->payment_status);
        $this->assertSame('paid', $fresh->status);
        $this->assertDatabaseHas('order_payments', [
            'order_id' => $order->id,
            'status' => 'paid',
            'provider_transaction_id' => 'CI241204.0001',
            'amount_received_minor' => 6500,
            'confirmed_by_user_id' => $this->manager->id,
        ]);
        $this->assertDatabaseHas('order_status_history', ['order_id' => $order->id, 'to_payment_status' => 'paid', 'actor_user_id' => $this->manager->id]);
    }

    public function test_a_transaction_id_cannot_pay_two_orders(): void
    {
        $first = $this->order(['payment_method' => 'mtn_momo', 'status' => 'awaiting_payment']);
        $second = $this->order(['payment_method' => 'mtn_momo', 'status' => 'awaiting_payment']);

        $this->actingAs($this->manager)->post(route('admin.orders.payment.confirm', $first), ['transaction_id' => 'TX-1', 'amount_received_minor' => 6500]);
        $this->actingAs($this->manager)
            ->post(route('admin.orders.payment.confirm', $second), ['transaction_id' => 'TX-1', 'amount_received_minor' => 6500])
            ->assertSessionHas('error');

        $this->assertSame('paid', $first->fresh()->payment_status);
        $this->assertSame('pending', $second->fresh()->payment_status);
    }

    public function test_cash_on_delivery_confirmation_does_not_require_transaction_id(): void
    {
        $order = $this->order(['payment_method' => 'cash_on_delivery', 'status' => 'out_for_delivery']);

        $this->actingAs($this->manager)
            ->post(route('admin.orders.payment.confirm', $order), ['amount_received_minor' => 6500])
            ->assertSessionHas('success');

        $this->assertSame('paid', $order->fresh()->payment_status);
        $this->assertSame('out_for_delivery', $order->fresh()->status, 'une commande déjà en livraison ne recule pas');
    }

    public function test_cancelled_order_payment_cannot_be_confirmed(): void
    {
        $order = $this->order(['payment_method' => 'mtn_momo', 'status' => 'cancelled']);

        $this->actingAs($this->manager)
            ->post(route('admin.orders.payment.confirm', $order), ['transaction_id' => 'TX-9', 'amount_received_minor' => 6500])
            ->assertSessionHas('error');

        $this->assertSame('pending', $order->fresh()->payment_status);
    }

    public function test_analyst_cannot_confirm_payments(): void
    {
        $order = $this->order(['payment_method' => 'mtn_momo', 'status' => 'awaiting_payment']);
        $analyst = User::factory()->create(['role' => 'analyst']);

        $this->actingAs($analyst)
            ->post(route('admin.orders.payment.confirm', $order), ['transaction_id' => 'TX-2', 'amount_received_minor' => 6500])
            ->assertForbidden();
    }

    public function test_order_page_shows_history_and_payments(): void
    {
        $order = $this->order(['payment_method' => 'mtn_momo', 'status' => 'awaiting_payment']);
        $this->actingAs($this->manager)->post(route('admin.orders.payment.confirm', $order), ['transaction_id' => 'TX-VIEW', 'amount_received_minor' => 6500]);

        $this->actingAs($this->manager)->get(route('admin.orders.show', $order))
            ->assertOk()
            ->assertSee('TX-VIEW')
            ->assertSee('Gestionnaire');
    }

    /** @param array<string, mixed> $overrides */
    private function order(array $overrides = []): Order
    {
        $order = Order::create(array_merge([
            'customer_email' => 'client@test.cg',
            'customer_name' => 'Client',
            'customer_phone' => '+242060000000',
            'delivery_address_text' => 'Brazzaville',
            'payment_method' => 'cash_on_delivery',
            'payment_status' => 'pending',
            'subtotal_minor' => 5000,
            'shipping_minor' => 1500,
            'total_minor' => 6500,
            'placed_at' => now(),
        ], array_diff_key($overrides, ['stock_reserved_at' => true])));

        if (array_key_exists('stock_reserved_at', $overrides)) {
            $order->forceFill(['stock_reserved_at' => $overrides['stock_reserved_at']])->save();
        }

        return $order;
    }

    private function payment(Order $order, string $provider): OrderPayment
    {
        return OrderPayment::create([
            'order_id' => $order->id,
            'provider' => $provider,
            'provider_reference' => 'REF-'.$order->order_number,
            'amount_minor' => (int) $order->total_minor,
            'status' => 'pending',
            'idempotency_key' => 'IDEM-'.$order->order_number,
        ]);
    }

    private function variant(int $stock): Variant
    {
        $product = Product::create([
            'origin' => 'backoffice', 'canonical_path' => '/produits/stock-'.uniqid(), 'slug' => 'stock-'.uniqid(),
            'title' => 'Vin', 'status' => 'published', 'published_at' => now(),
        ]);

        return Variant::create([
            'product_id' => $product->id, 'sku' => 'STK-'.uniqid(), 'price_minor' => 1000,
            'currency_code' => 'XAF', 'is_default' => true, 'status' => 'active', 'stock' => $stock,
        ]);
    }
}
