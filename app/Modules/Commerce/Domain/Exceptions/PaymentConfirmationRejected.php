<?php

declare(strict_types=1);

namespace App\Modules\Commerce\Domain\Exceptions;

use DomainException;

/** Confirmation de paiement refusée (montant, transaction déjà utilisée, commande annulée…). */
final class PaymentConfirmationRejected extends DomainException {}
