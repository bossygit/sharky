<?php

declare(strict_types=1);

namespace App\Modules\Commerce\Application;

use Illuminate\Console\Command;

class SweepStockAlertsCommand extends Command
{
    protected $signature = 'stock-alerts:sweep';

    protected $description = 'Libère les alertes « retour en stock » des produits revenus et supprime les alertes envoyées anciennes';

    public function handle(StockAlertService $alerts): int
    {
        $released = $alerts->releaseAll();
        $purged = $alerts->purgeOld();

        $this->info(sprintf('%d alerte(s) libérée(s), %d alerte(s) ancienne(s) supprimée(s).', $released, $purged));

        return self::SUCCESS;
    }
}
