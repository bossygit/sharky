<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Application;

use Illuminate\Console\Command;

/**
 * Liste les médias orphelins ; avec --force, supprime ceux uploadés depuis le back-office.
 * Sans --force, la commande ne modifie rien.
 */
class PruneOrphanMediaCommand extends Command
{
    protected $signature = 'media:prune-orphans {--force : Supprimer réellement les orphelins uploadés depuis le back-office}';

    protected $description = 'Liste (et supprime avec --force) les images orphelines du back-office';

    public function handle(OrphanMediaCleaner $cleaner): int
    {
        $managed = 0;
        $unmanaged = 0;
        $deleted = 0;

        foreach ($cleaner->orphans() as $media) {
            if (! $cleaner->isManaged($media)) {
                $unmanaged++;

                continue;
            }
            $managed++;
            if ($this->option('force') && $cleaner->deleteIfOrphan($media)) {
                $deleted++;
            }
        }

        $this->info("Orphelins back-office : {$managed} · orphelins hors back-office (non supprimés) : {$unmanaged}");
        if ($this->option('force')) {
            $this->info("Supprimés : {$deleted}");
        } elseif ($managed > 0) {
            $this->line('Relancer avec --force pour supprimer les orphelins back-office.');
        }

        return self::SUCCESS;
    }
}
