<?php

declare(strict_types=1);

namespace App\Modules\Search\Domain\Events;

use App\Modules\Search\Domain\Models\SearchLog;

/**
 * Événement de domaine publié par Search quand une recherche ne renvoie rien.
 * Les autres modules (Demand…) s'y abonnent au lieu d'être appelés directement (ARCH-01).
 */
final class SearchReturnedNoResults
{
    public function __construct(public readonly SearchLog $log) {}
}
