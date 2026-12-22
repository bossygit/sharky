<?php

declare(strict_types=1);

namespace App\Modules\Commerce\Domain;

/**
 * Statut logistique d'une commande et transitions autorisées (PAY-03).
 *
 *   pending ──► awaiting_payment ──► paid ──► preparing ──► out_for_delivery ──► delivered
 *      │                │              │           ▲  │              │
 *      └──► preparing   └──► cancelled └──► cancelled  └── cancelled ◄┘ (retour en préparation possible)
 *
 * `pending` → `preparing` couvre le paiement à la livraison (préparé avant d'être payé).
 * `delivered` est accessible depuis toute commande en cours : la boutique peut enregistrer une
 * livraison déjà faite sans passer par chaque étape.
 * `delivered` et `cancelled` sont terminaux.
 */
enum OrderStatus: string
{
    case Pending = 'pending';
    case AwaitingPayment = 'awaiting_payment';
    case Paid = 'paid';
    case Preparing = 'preparing';
    case OutForDelivery = 'out_for_delivery';
    case Delivered = 'delivered';
    case Cancelled = 'cancelled';

    /** @return list<self> */
    public function allowedTransitions(): array
    {
        return match ($this) {
            self::Pending => [self::AwaitingPayment, self::Paid, self::Preparing, self::Delivered, self::Cancelled],
            self::AwaitingPayment => [self::Paid, self::Preparing, self::Delivered, self::Cancelled],
            self::Paid => [self::Preparing, self::Delivered, self::Cancelled],
            self::Preparing => [self::OutForDelivery, self::Delivered, self::Cancelled],
            self::OutForDelivery => [self::Delivered, self::Preparing, self::Cancelled],
            self::Delivered, self::Cancelled => [],
        };
    }

    public function canTransitionTo(self $target): bool
    {
        return in_array($target, $this->allowedTransitions(), true);
    }

    public function isTerminal(): bool
    {
        return $this->allowedTransitions() === [];
    }

    public function label(): string
    {
        return match ($this) {
            self::Pending => 'En attente de confirmation',
            self::AwaitingPayment => 'En attente de paiement',
            self::Paid => 'Payée',
            self::Preparing => 'En préparation',
            self::OutForDelivery => 'En livraison',
            self::Delivered => 'Livrée',
            self::Cancelled => 'Annulée',
        };
    }
}
