<?php

declare(strict_types=1);

namespace App\Modules\Commerce\Application;

use App\Models\User;
use App\Modules\Commerce\Domain\Exceptions\PaymentConfirmationRejected;
use App\Modules\Commerce\Domain\Models\Order;
use App\Modules\Commerce\Domain\Models\OrderPayment;
use App\Modules\Commerce\Domain\OrderStatus;
use App\Modules\Commerce\Domain\PaymentStatus;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Confirmation manuelle d'un paiement par un gestionnaire (PAY-03, PAY-04).
 *
 * Décision métier : pour Mobile Money (USSD), l'identifiant de transaction opérateur est
 * OBLIGATOIRE et ne peut servir qu'une fois. Le montant reçu doit égaler le total.
 * L'auteur et l'heure sont tracés (order_payments + order_status_history).
 * Pour le paiement à la livraison (espèces), la référence est facultative (reçu).
 */
final class ManualPaymentConfirmation
{
    /** Moyens de paiement pour lesquels l'identifiant de transaction est exigé. */
    private const REQUIRES_TRANSACTION_ID = ['airtel_money', 'mtn_momo'];

    public static function requiresTransactionId(Order $order): bool
    {
        return in_array($order->payment_method, self::REQUIRES_TRANSACTION_ID, true);
    }

    /** @throws PaymentConfirmationRejected */
    public function confirm(Order $order, User $actor, ?string $transactionId, int $amountReceivedMinor, ?string $note = null): OrderPayment
    {
        $transactionId = $transactionId !== null ? trim($transactionId) : '';
        if ($transactionId === '' && self::requiresTransactionId($order)) {
            throw new PaymentConfirmationRejected('L\'identifiant de transaction opérateur est obligatoire pour ce moyen de paiement.');
        }

        return DB::transaction(function () use ($order, $actor, $transactionId, $amountReceivedMinor, $note): OrderPayment {
            $order = Order::query()->whereKey($order->id)->lockForUpdate()->firstOrFail();

            if ($order->payment_status === PaymentStatus::Paid->value) {
                throw new PaymentConfirmationRejected('Cette commande est déjà payée.');
            }
            if ($order->status === OrderStatus::Cancelled->value) {
                throw new PaymentConfirmationRejected('Commande annulée : le paiement ne peut pas être confirmé.');
            }
            if ($amountReceivedMinor !== (int) $order->total_minor) {
                throw new PaymentConfirmationRejected(sprintf(
                    'Montant reçu (%s) différent du total de la commande (%s).',
                    number_format($amountReceivedMinor, 0, ',', ' '),
                    number_format((int) $order->total_minor, 0, ',', ' '),
                ));
            }

            $payment = OrderPayment::query()
                ->where('order_id', $order->id)
                ->where('provider', $order->payment_method)
                ->lockForUpdate()
                ->latest('id')
                ->first()
                ?? new OrderPayment([
                    'order_id' => $order->id,
                    'provider' => $order->payment_method,
                    'amount_minor' => (int) $order->total_minor,
                    'idempotency_key' => (string) Str::uuid(),
                ]);

            try {
                DB::transaction(fn () => $payment->fill([
                    'status' => PaymentStatus::Paid->value,
                    'provider_transaction_id' => $transactionId !== '' ? $transactionId : null,
                    'amount_received_minor' => $amountReceivedMinor,
                    'currency_code' => strtoupper((string) $order->currency_code),
                    'confirmed_by_user_id' => $actor->id,
                    'confirmed_at' => now(),
                ])->save());
            } catch (UniqueConstraintViolationException) {
                throw new PaymentConfirmationRejected('Cette transaction a déjà servi à payer une autre commande.');
            }

            $order->markPaid('admin', $actor->id, trim(sprintf(
                'Paiement confirmé manuellement%s.%s',
                $transactionId !== '' ? ' (transaction '.$transactionId.')' : '',
                $note ? ' '.$note : '',
            )));

            return $payment;
        });
    }
}
