<?php

declare(strict_types=1);

namespace App\Modules\Commerce\Infrastructure\Payments;

use App\Modules\Commerce\Contracts\PaymentProvider;
use App\Modules\Commerce\Contracts\WebhookNotification;
use App\Modules\Commerce\Domain\Models\Order;
use Illuminate\Http\Request;

/**
 * Intégration Airtel Money — V2 stub avec instructions USSD.
 * Brancher l'API officielle via AIRTEL_MONEY_* dans .env.
 */
class AirtelMoneyProvider implements PaymentProvider
{
    public function code(): string
    {
        return 'airtel_money';
    }

    public function label(): string
    {
        return (string) config('commerce.payments.airtel_money.label', 'Airtel Money');
    }

    public function isEnabled(): bool
    {
        return (bool) config('commerce.payments.airtel_money.enabled', true);
    }

    public function initiate(Order $order): array
    {
        $reference = 'AM-'.$order->order_number;
        $merchant = config('commerce.payments.airtel_money.merchant_code') ?: 'NASANDE';

        $order->payment_status = 'pending';
        $order->status = 'awaiting_payment';
        $order->save();

        $instructions = sprintf(
            'Composez *128# puis sélectionnez « Payer un marchand ». Code marchand : %s. Montant : %s FCFA. Référence : %s.',
            $merchant,
            number_format($order->total_minor, 0, ',', ' '),
            $reference,
        );

        return [
            'status' => 'pending',
            'provider_reference' => $reference,
            'instructions' => $instructions,
            'payload' => ['merchant_code' => $merchant],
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
            secret: (string) config('commerce.payments.airtel_money.webhook_secret'),
            signatureHeader: 'X-Airtel-Signature',
            referenceFields: ['reference'],
            transactionFields: ['transaction_id', 'airtel_money_id'],
        );
    }
}
