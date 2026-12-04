<?php

declare(strict_types=1);

namespace App\Modules\Search\Application;

use Illuminate\Console\Command;

/**
 * Mesure la pertinence de la recherche sur un jeu de requêtes de référence (SRCH-01).
 * Lecture seule : n'écrit ni journal de recherche ni signal de demande.
 *
 * Usage : php artisan search:evaluate [--file=database/data/search-reference.json]
 */
class EvaluateSearchCommand extends Command
{
    protected $signature = 'search:evaluate {--file=database/data/search-reference.json : Jeu de requêtes de référence}';

    protected $description = 'Évalue la recherche sur un jeu de requêtes de référence (rappel par cas)';

    public function handle(SearchService $search): int
    {
        $path = base_path((string) $this->option('file'));
        $data = is_file($path) ? json_decode((string) file_get_contents($path), true) : null;
        if (! is_array($data) || ! isset($data['cases'])) {
            $this->error("Jeu de référence introuvable ou invalide : {$path}");

            return self::FAILURE;
        }

        $rows = [];
        $passed = 0;
        foreach ($data['cases'] as $case) {
            $titles = $search->search((string) $case['query'], 24)->pluck('title')->all();
            $expected = (array) $case['expect'];
            $ok = $expected === []
                ? $titles === []
                : array_diff($expected, $titles) === [];
            $passed += $ok ? 1 : 0;

            $rows[] = [
                $ok ? 'OK' : 'ÉCHEC',
                $case['query'],
                $case['kind'] ?? '',
                count($titles),
                $ok ? '' : (implode(' | ', array_diff($expected, $titles)) ?: '(résultats inattendus)'),
            ];
        }

        $this->table(['', 'Requête', 'Type', 'Résultats', 'Attendus manquants'], $rows);
        $this->info(sprintf('Score : %d / %d cas réussis (moteur : %s).', $passed, count($rows), config('scout.driver')));

        return self::SUCCESS;
    }
}
