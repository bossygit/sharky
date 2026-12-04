<?php

declare(strict_types=1);

namespace App\Modules\Commerce\Domain\Exceptions;

use DomainException;

/** Transition d'état refusée (statut de commande ou de paiement). */
final class InvalidOrderTransition extends DomainException {}
