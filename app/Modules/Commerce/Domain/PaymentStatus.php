<?php

declare(strict_types=1);

namespace App\Modules\Commerce\Domain;

/**
 * Statut de paiement d'une commande (PAY-03).
 *
 * `paid` n'est jamais atteint par un simple changement de statut : uniquement via
 * Order::markPaid(), appelé par un webhook vérifié ou par une confirmation manuelle
 * tracée (ManualPaymentConfirmation), y compris quand « payé » est choisi dans la liste de l'admin.
 */
enum PaymentStatus: string
{
    case Pending = 'pending';
    case Processing = 'processing';
    case Paid = 'paid';
    case Failed = 'failed';
    case Refunded = 'refunded';

    /**
     * Transitions qu'un gestionnaire peut appliquer directement (hors confirmation de paiement).
     *
     * @return list<self>
     */
    public function manualTransitions(): array
    {
        return match ($this) {
            self::Pending => [self::Processing, self::Failed],
            self::Processing => [self::Pending, self::Failed],
            self::Failed => [self::Pending],
            self::Paid => [self::Refunded],
            self::Refunded => [],
        };
    }

    public function label(): string
    {
        return match ($this) {
            self::Pending => 'en attente',
            self::Processing => 'en cours de vérification',
            self::Paid => 'payé',
            self::Failed => 'échoué',
            self::Refunded => 'remboursé',
        };
    }
}
