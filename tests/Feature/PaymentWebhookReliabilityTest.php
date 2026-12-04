<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Modules\Commerce\Domain\Models\Order;
use App\Modules\Commerce\Domain\Models\OrderPayment;
use App\Modules\Commerce\Domain\Models\PaymentWebhookEvent;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * PAY-01 / PAY-02 : webhooks idempotents, statuts intermédiaires, montant, devise,
 * unicité de la transaction opérateur, signatures.
 */
class PaymentWebhookReliabilityTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config([
            'commerce.payments.airtel_money.webhook_secret' => 'airtel-secret',
            'commerce.payments.mtn_momo.webhook_secret' => 'mtn-secret',
        ]);
    }

    public function test_replayed_notification_is_processed_only_once(): void
    {
        $order = $this->orderWithPayment('airtel_money');
        $body = $this->airtelBody($order, 'SUCCESS', 'TX-REPLAY');

        $this->airtel($body)->assertOk()->assertJson(['outcome' => 'paid']);
        $this->airtel($body)->assertOk()->assertJson(['outcome' => 'duplicate']);

        $this->assertSame(1, PaymentWebhookEvent::count());
        $this->assertSame(1, $order->statusHistory()->where('to_payment_status', 'paid')->count());
    }

    public function test_pending_then_success_ends_paid(): void
    {
        $order = $this->orderWithPayment('airtel_money');

        $this->airtel($this->airtelBody($order, 'PENDING'))->assertJson(['outcome' => 'pending_recorded']);
        $this->assertSame('processing', $order->fresh()->payment_status);

        $this->airtel($this->airtelBody($order, 'SUCCESS', 'TX-1'))->assertJson(['outcome' => 'paid']);
        $this->assertSame('paid', $order->fresh()->payment_status);
    }

    public function test_failure_then_success_ends_paid(): void
    {
        $order = $this->orderWithPayment('airtel_money');

        $this->airtel($this->airtelBody($order, 'FAILED'))->assertJson(['outcome' => 'failed_recorded']);
        $this->assertSame('failed', $order->fresh()->payment_status);

        $this->airtel($this->airtelBody($order, 'SUCCESS', 'TX-2'))->assertJson(['outcome' => 'paid']);
        $this->assertSame('paid', $order->fresh()->payment_status);
    }

    public function test_failure_after_success_never_downgrades_payment(): void
    {
        $order = $this->orderWithPayment('airtel_money');

        $this->airtel($this->airtelBody($order, 'SUCCESS', 'TX-3'));
        $this->airtel($this->airtelBody($order, 'FAILED'))->assertJson(['outcome' => 'ignored_already_paid']);

        $this->assertSame('paid', $order->fresh()->payment_status);
        $this->assertSame('paid', OrderPayment::firstOrFail()->status);
    }

    public function test_amount_mismatch_is_held_for_review(): void
    {
        $order = $this->orderWithPayment('airtel_money');

        $this->airtel($this->airtelBody($order, 'SUCCESS', 'TX-4', amount: 100))
            ->assertOk()->assertJson(['outcome' => 'held_amount_mismatch']);

        $this->assertSame('pending', $order->fresh()->payment_status);
        $this->assertSame('amount_mismatch', OrderPayment::firstOrFail()->payload['review']['reason']);
    }

    public function test_currency_mismatch_is_held_for_review(): void
    {
        $order = $this->orderWithPayment('airtel_money');

        $this->airtel($this->airtelBody($order, 'SUCCESS', 'TX-5', currency: 'EUR'))
            ->assertJson(['outcome' => 'held_amount_mismatch']);

        $this->assertSame('pending', $order->fresh()->payment_status);
    }

    public function test_success_without_amount_or_transaction_id_is_held(): void
    {
        $order = $this->orderWithPayment('airtel_money');

        $this->airtel(json_encode(['reference' => 'AM-'.$order->order_number, 'status' => 'SUCCESS']))
            ->assertJson(['outcome' => 'held_missing_amount']);
        $this->airtel($this->airtelBody($order, 'SUCCESS', null))
            ->assertJson(['outcome' => 'held_missing_transaction_id']);

        $this->assertSame('pending', $order->fresh()->payment_status);
    }

    public function test_one_operator_transaction_cannot_pay_two_orders(): void
    {
        $first = $this->orderWithPayment('airtel_money');
        $second = $this->orderWithPayment('airtel_money');

        $this->airtel($this->airtelBody($first, 'SUCCESS', 'TX-SHARED'))->assertJson(['outcome' => 'paid']);
        $this->airtel($this->airtelBody($second, 'SUCCESS', 'TX-SHARED'))->assertJson(['outcome' => 'held_duplicate_transaction']);

        $this->assertSame('paid', $first->fresh()->payment_status);
        $this->assertSame('pending', $second->fresh()->payment_status);
    }

    public function test_invalid_or_missing_signature_is_rejected_without_side_effects(): void
    {
        $order = $this->orderWithPayment('airtel_money');
        $body = $this->airtelBody($order, 'SUCCESS', 'TX-6');

        $this->airtel($body, signature: hash_hmac('sha256', $body, 'wrong-secret'))->assertStatus(400);
        $this->airtel($body, signature: '')->assertStatus(400);

        $this->assertSame(0, PaymentWebhookEvent::count());
        $this->assertSame('pending', $order->fresh()->payment_status);
    }

    public function test_unknown_reference_returns_404_and_allows_a_later_retry(): void
    {
        $body = json_encode(['reference' => 'AM-INCONNU', 'transaction_id' => 'TX-7', 'amount' => 6500, 'currency' => 'XAF', 'status' => 'SUCCESS']);

        $this->airtel($body)->assertNotFound();
        $this->assertSame(0, PaymentWebhookEvent::count(), 'la clé est libérée pour une nouvelle tentative');
    }

    public function test_mtn_notification_with_operator_fields_marks_paid(): void
    {
        $order = $this->orderWithPayment('mtn_momo');
        $body = json_encode([
            'externalId' => 'MTN-'.$order->order_number,
            'financialTransactionId' => '1234567890',
            'amount' => '6500',
            'currency' => 'XAF',
            'status' => 'SUCCESSFUL',
        ]);

        $this->call('POST', '/webhooks/payments/mtn', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X-Mtn-Signature' => hash_hmac('sha256', $body, 'mtn-secret'),
        ], $body)->assertOk()->assertJson(['outcome' => 'paid']);

        $this->assertSame('paid', $order->fresh()->payment_status);
        $this->assertSame('1234567890', OrderPayment::firstOrFail()->provider_transaction_id);
    }

    private function orderWithPayment(string $provider): Order
    {
        $order = Order::create([
            'customer_email' => 'client@test.cg',
            'customer_name' => 'Client',
            'customer_phone' => '+242060000000',
            'delivery_address_text' => 'Brazzaville',
            'status' => 'awaiting_payment',
            'payment_method' => $provider,
            'payment_status' => 'pending',
            'subtotal_minor' => 5000,
            'shipping_minor' => 1500,
            'total_minor' => 6500,
            'placed_at' => now(),
        ]);

        OrderPayment::create([
            'order_id' => $order->id,
            'provider' => $provider,
            'provider_reference' => ($provider === 'mtn_momo' ? 'MTN-' : 'AM-').$order->order_number,
            'amount_minor' => 6500,
            'status' => 'pending',
            'idempotency_key' => 'IDEM-'.$order->order_number,
        ]);

        return $order;
    }

    private function airtelBody(Order $order, string $status, ?string $transactionId = null, int $amount = 6500, string $currency = 'XAF'): string
    {
        return (string) json_encode(array_filter([
            'reference' => 'AM-'.$order->order_number,
            'transaction_id' => $transactionId,
            'amount' => $amount,
            'currency' => $currency,
            'status' => $status,
        ], fn ($v) => $v !== null));
    }

    private function airtel(string $body, ?string $signature = null): TestResponse
    {
        return $this->call('POST', '/webhooks/payments/airtel', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X-Airtel-Signature' => $signature ?? hash_hmac('sha256', $body, 'airtel-secret'),
        ], $body);
    }
}
