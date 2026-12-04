<?php

declare(strict_types=1);

namespace App\Modules\Behavior\Application;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Conservation des données comportementales (TRK-02).
 *
 * Sans --force : compte seulement ce qui serait supprimé (aucune écriture).
 * Avec --force : supprime par lots les lignes plus anciennes que les durées de
 * config/behavior.php (retention_days). Seuls les événements de domaine issus du
 * tracking (visitor_session, search) sont concernés ; l'historique métier (produits,
 * enrichissement) est conservé.
 *
 * ⚠️ Non planifiée par défaut : les durées doivent être validées (métier + juridique).
 */
class PruneBehaviorDataCommand extends Command
{
    protected $signature = 'behavior:prune {--force : Supprimer réellement (sinon simple comptage)}';

    protected $description = 'Applique la durée de conservation des données comportementales (comptage seul sans --force)';

    public function handle(): int
    {
        $days = (array) config('behavior.retention_days', []);
        $targets = [
            ['behavior_events', 'occurred_at', $days['behavior_events'] ?? 180, null],
            ['search_logs', 'occurred_at', $days['search_logs'] ?? 365, null],
            ['domain_events', 'occurred_at', $days['domain_events'] ?? 365, ['visitor_session', 'search']],
            ['visitor_sessions', 'last_seen_at', $days['visitor_sessions'] ?? 400, null],
        ];

        $rows = [];
        foreach ($targets as [$table, $column, $retention, $aggregateTypes]) {
            $cutoff = now()->subDays((int) $retention);
            $query = fn () => DB::table($table)
                ->where($column, '<', $cutoff)
                ->when($aggregateTypes, fn ($q) => $q->whereIn('aggregate_type', $aggregateTypes));

            $count = $query()->count();
            $deleted = 0;

            if ($this->option('force') && $count > 0) {
                do {
                    $ids = $query()->orderBy('id')->limit(1000)->pluck('id');
                    $deleted += $ids->isEmpty() ? 0 : DB::table($table)->whereIn('id', $ids)->delete();
                } while ($ids->count() === 1000);
            }

            $rows[] = [$table, "{$retention} j", $cutoff->toDateString(), $count, $this->option('force') ? $deleted : '—'];
        }

        $this->table(['Table', 'Conservation', 'Avant le', 'Concernées', 'Supprimées'], $rows);
        if (! $this->option('force')) {
            $this->line('Comptage uniquement. Relancer avec --force pour supprimer.');
        }

        return self::SUCCESS;
    }
}
