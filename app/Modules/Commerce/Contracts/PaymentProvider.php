<?php

declare(strict_types=1);

namespace App\Modules\Commerce\Contracts;

use App\Modules\Commerce\Domain\Models\Order;
use Illuminate\Http\Request;

/**
 * Contrat d'un moyen de paiement (PAY-04).
 *
 * Deux familles coexistent :
 *  - parcours MANUELS (USSD marchand, espèces) : requiresManualConfirmation() = true ;
 *    le paiement n'est jamais considéré comme confirmé tant qu'un gestionnaire ne l'a pas
 *    validé avec une preuve (ManualPaymentConfirmation) ;
 *  - intégrations API opérateur (à brancher) : confirmation par webhook vérifié
 *    (parseWebhook) puis PaymentWebhookProcessor, sans changer le reste du module.
 */
interface PaymentProvider
{
    public function code(): string;

    public function label(): string;

    public function isEnabled(): bool;

    /** true tant que la confirmation repose sur une vérification humaine (USSD, espèces). */
    public function requiresManualConfirmation(): bool;

    /** @return array{status:string,provider_reference:?string,instructions:?string,payload:array} */
    public function initiate(Order $order): array;

    /**
     * Vérifie l'authenticité de la notification et la normalise.
     *
     * @throws InvalidWebhook
     */
    public function parseWebhook(Request $request): WebhookNotification;
}
