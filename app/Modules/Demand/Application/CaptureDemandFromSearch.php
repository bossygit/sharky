<?php

declare(strict_types=1);

namespace App\Modules\Demand\Application;

use App\Modules\Search\Domain\Events\SearchReturnedNoResults;

/**
 * Abonnement du module Demand aux recherches sans résultat (ARCH-01).
 * Synchrone pour conserver le comportement existant ; pourra implémenter ShouldQueue
 * quand un worker de queue sera disponible en production.
 */
final class CaptureDemandFromSearch
{
    public function __construct(private DemandCaptureService $demand) {}

    public function handle(SearchReturnedNoResults $event): void
    {
        $this->demand->captureFromSearchLog($event->log);
    }
}
