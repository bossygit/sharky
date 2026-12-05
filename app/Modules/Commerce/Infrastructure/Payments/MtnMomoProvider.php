<?php

declare(strict_types=1);

namespace App\Modules\Commerce\Infrastructure\Payments;

use App\Modules\Commerce\Contracts\PaymentProvider;
use App\Modules\Commerce\Contracts\WebhookNotification;
use App\Modules\Commerce\Domain\Models\Order;
use Illuminate\Http\Request;

/**
 * Intégration MTN MoMo — V2 stub avec instructions USSD.
 * Brancher l'API officielle via MTN_MOMO_* dans .env.
 */
class MtnMomoProvider implements PaymentProvider
{
    public function code(): string
    {
        return 'mtn_momo';
    }

    public function label(): string
    {
        return (string) config('commerce.payments.mtn_momo.label', 'MTN Mobile Money');
    }

    public function isEnabled(): bool
    {
        return (bool) config('commerce.payments.mtn_momo.enabled', true);
    }

    public function initiate(Order $order): array
    {
        $reference = 'MTN-'.$order->order_number;

        $order->payment_status = 'pending';
        $order->status = 'awaiting_payment';
        $order->save();

        $instructions = sprintf(
            'Composez *133# puis « Paiement marchand ». Montant : %s FCFA. Référence commande : %s.',
            number_format($order->total_minor, 0, ',', ' '),
            $reference,
        );

        return [
            'status' => 'pending',
            'provider_reference' => $reference,
            'instructions' => $instructions,
            'payload' => ['reference' => $reference],
        ];
    }

    /** Parcours USSD marchand : aucune API opérateur appelée, confirmation humaine requise. */
    public function requiresManualConfirmation(): bool
    {
        return true;
    }

    public function parseWebhook(Request $request): WebhookNotification
    {
        return (new SignedWebhookParser)->parse(
            request: $request,
            secret: (string) config('commerce.payments.mtn_momo.webhook_secret'),
            signatureHeader: 'X-Mtn-Signature',
            referenceFields: ['externalId', 'reference'],
            transactionFields: ['financialTransactionId', 'transaction_id'],
        );
    }
}
