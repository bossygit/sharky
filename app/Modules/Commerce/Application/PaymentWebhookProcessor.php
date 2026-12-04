<?php

declare(strict_types=1);

namespace App\Modules\Commerce\Application;

use App\Modules\Commerce\Contracts\InvalidWebhook;
use App\Modules\Commerce\Contracts\WebhookNotification;
use App\Modules\Commerce\Domain\Models\Order;
use App\Modules\Commerce\Domain\Models\OrderPayment;
use App\Modules\Commerce\Domain\Models\PaymentWebhookEvent;
use App\Modules\Commerce\Domain\PaymentStatus;
use App\Modules\Commerce\Infrastructure\Payments\PaymentManager;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Traitement idempotent et transactionnel des notifications de paiement (PAY-01, PAY-02).
 *
 * Garanties :
 *  - anti-rejeu : une notification identique (même clé d'événement) n'est traitée qu'une fois
 *    (contrainte unique payment_webhook_events(provider, event_key)) ;
 *  - concurrence : paiement et commande verrouillés (lockForUpdate) dans une transaction ;
 *  - un statut intermédiaire (pending) ou un échec ne bloque jamais un succès ultérieur ;
 *  - un succès n'est appliqué que si montant ET devise correspondent, avec un identifiant de
 *    transaction opérateur jamais utilisé (unicité en base) ; sinon le paiement est mis en attente
 *    de revue, sans être marqué payé ;
 *  - un paiement déjà payé n'est jamais rétrogradé.
 */
final class PaymentWebhookProcessor
{
    public function __construct(private PaymentManager $payments) {}

    /** @return array{http:int, outcome:string} */
    public function process(string $providerCode, Request $request): array
    {
        try {
            $notification = $this->payments->get($providerCode)->parseWebhook($request);
        } catch (InvalidWebhook $e) {
            Log::warning('Webhook de paiement rejeté.', ['provider' => $providerCode, 'reason' => $e->getMessage()]);

            return ['http' => 400, 'outcome' => $e->getMessage()];
        }

        $inserted = PaymentWebhookEvent::query()->insertOrIgnore([
            'provider' => $providerCode,
            'event_key' => $notification->eventKey,
            'normalized_status' => $notification->status,
            'payload' => json_encode($request->json()->all() ?: $request->all(), JSON_UNESCAPED_UNICODE),
            'received_at' => now(),
        ]);
        if ($inserted === 0) {
            return ['http' => 200, 'outcome' => 'duplicate'];
        }

        $event = PaymentWebhookEvent::query()
            ->where('provider', $providerCode)
            ->where('event_key', $notification->eventKey)
            ->firstOrFail();

        $outcome = DB::transaction(function () use ($providerCode, $notification, $event): string {
            $payment = OrderPayment::query()
                ->where('provider', $providerCode)
                ->where('provider_reference', $notification->providerReference)
                ->lockForUpdate()
                ->first();

            if (! $payment) {
                return 'payment_not_found';
            }

            $event->order_payment_id = $payment->id;
            $order = Order::query()->whereKey($payment->order_id)->lockForUpdate()->firstOrFail();

            return match ($notification->status) {
                WebhookNotification::PENDING => $this->onPending($payment, $order),
                WebhookNotification::FAILED => $this->onFailed($payment, $order),
                WebhookNotification::SUCCEEDED => $this->onSucceeded($payment, $order, $notification, $providerCode),
                default => 'unknown_status',
            };
        });

        if ($outcome === 'payment_not_found') {
            // Libère la clé : une nouvelle tentative de l'opérateur pourra être traitée.
            $event->delete();
            Log::warning('Webhook de paiement sans paiement correspondant.', [
                'provider' => $providerCode,
                'reference' => $notification->providerReference,
            ]);

            return ['http' => 404, 'outcome' => $outcome];
        }

        $event->outcome = $outcome;
        $event->processed_at = now();
        $event->save();

        if (str_starts_with($outcome, 'held_')) {
            Log::warning('Paiement mis en attente de revue.', [
                'provider' => $providerCode,
                'order_payment_id' => $event->order_payment_id,
                'outcome' => $outcome,
            ]);
        }

        return ['http' => 200, 'outcome' => $outcome];
    }

    private function onPending(OrderPayment $payment, Order $order): string
    {
        if ($payment->status === PaymentStatus::Pending->value) {
            $payment->status = PaymentStatus::Processing->value;
            $payment->save();
        }
        if ($order->payment_status === PaymentStatus::Pending->value) {
            $order->changePaymentStatus(PaymentStatus::Processing, 'webhook', note: 'Paiement en cours chez l\'opérateur.');
        }

        return 'pending_recorded';
    }

    private function onFailed(OrderPayment $payment, Order $order): string
    {
        if ($payment->status === PaymentStatus::Paid->value) {
            return 'ignored_already_paid';
        }

        $payment->status = PaymentStatus::Failed->value;
        $payment->save();
        $order->markPaymentFailed('webhook', 'Échec signalé par l\'opérateur.');

        return 'failed_recorded';
    }

    private function onSucceeded(OrderPayment $payment, Order $order, WebhookNotification $n, string $providerCode): string
    {
        if ($payment->status === PaymentStatus::Paid->value) {
            return 'already_paid';
        }
        if ($n->amountMinor === null || $n->currency === null) {
            return 'held_missing_amount';
        }
        if ($n->amountMinor !== (int) $payment->amount_minor || $n->currency !== strtoupper((string) $order->currency_code)) {
            $payment->payload = array_merge($payment->payload ?? [], ['review' => [
                'reason' => 'amount_mismatch',
                'expected' => [(int) $payment->amount_minor, $order->currency_code],
                'received' => [$n->amountMinor, $n->currency],
            ]]);
            $payment->save();

            return 'held_amount_mismatch';
        }
        if ($n->transactionId === null) {
            return 'held_missing_transaction_id';
        }

        try {
            // Point de sauvegarde : une violation d'unicité ne doit pas annuler toute la transaction.
            DB::transaction(function () use ($payment, $n) {
                $payment->fill([
                    'status' => PaymentStatus::Paid->value,
                    'provider_transaction_id' => $n->transactionId,
                    'amount_received_minor' => $n->amountMinor,
                    'currency_code' => $n->currency,
                    'webhook_received_at' => now(),
                ])->save();
            });
        } catch (UniqueConstraintViolationException) {
            Log::warning('Transaction opérateur déjà utilisée par un autre paiement.', [
                'provider' => $providerCode,
                'transaction_id' => $n->transactionId,
            ]);

            return 'held_duplicate_transaction';
        }

        $order->markPaid('webhook', note: 'Paiement confirmé par l\'opérateur (transaction '.$n->transactionId.').');

        return 'paid';
    }
}
