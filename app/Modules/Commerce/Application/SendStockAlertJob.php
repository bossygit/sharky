<?php

declare(strict_types=1);

namespace App\Modules\Commerce\Application;

use App\Modules\Commerce\Domain\Models\StockAlert;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

/**
 * Envoi automatique d'une alerte « retour en stock » (API WhatsApp Cloud). Après le dernier essai,
 * l'alerte reste « à prévenir » dans l'admin, avec l'erreur, pour un envoi à la main.
 */
class SendStockAlertJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 3;

    /** @var list<int> */
    public array $backoff = [60, 600];

    public function __construct(public int $alertId) {}

    public function handle(StockAlertService $alerts): void
    {
        $alert = StockAlert::query()->find($this->alertId);
        if ($alert !== null) {
            $alerts->sendAutomatically($alert);
        }
    }
}
