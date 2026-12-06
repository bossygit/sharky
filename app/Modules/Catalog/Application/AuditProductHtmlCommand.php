<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Application;

use App\Modules\Catalog\Domain\Models\Product;
use App\Modules\Catalog\Domain\Services\ProductHtmlSanitizer;
use Illuminate\Console\Command;

/**
 * Contrôle en lecture seule (SEC-03) : liste les descriptions produit dont le HTML
 * stocké perdrait des balises ou attributs une fois assaini. Ne modifie aucune donnée.
 *
 * Usage : php artisan catalog:audit-html
 */
class AuditProductHtmlCommand extends Command
{
    protected $signature = 'catalog:audit-html {--limit=50 : Nombre maximal de lignes détaillées}';

    protected $description = 'Liste (sans rien modifier) les descriptions produit altérées par la sanitisation HTML';

    private const FIELDS = ['short_description_html', 'description_html'];

    public function handle(ProductHtmlSanitizer $sanitizer): int
    {
        $scanned = 0;
        $rows = [];
        $removedTotals = [];

        Product::withTrashed()
            ->select(['id', 'title', ...self::FIELDS])
            ->chunkById(200, function ($products) use ($sanitizer, &$scanned, &$rows, &$removedTotals) {
                foreach ($products as $product) {
                    $scanned++;
                    foreach (self::FIELDS as $field) {
                        $raw = $product->getRawOriginal($field);
                        if ($raw === null || trim((string) $raw) === '') {
                            continue;
                        }
                        $removed = $this->removedMarkup((string) $raw, (string) $sanitizer->sanitize((string) $raw));
                        if ($removed === []) {
                            continue;
                        }
                        foreach ($removed as $item => $count) {
                            $removedTotals[$item] = ($removedTotals[$item] ?? 0) + $count;
                        }
                        $rows[] = [$product->id, mb_strimwidth((string) $product->title, 0, 50, '…'), $field, implode(', ', array_keys($removed))];
                    }
                }
            });

        $this->info("{$scanned} produit(s) analysé(s), ".count($rows).' description(s) altérée(s) par la sanitisation.');

        if ($rows !== []) {
            arsort($removedTotals);
            $this->table(['Élément retiré', 'Occurrences'], array_map(null, array_keys($removedTotals), array_values($removedTotals)));
            $this->table(['ID', 'Produit', 'Champ', 'Retiré'], array_slice($rows, 0, (int) $this->option('limit')));
        }

        return self::SUCCESS;
    }

    /**
     * Balises (« tag ») et attributs (« tag@attr ») présents dans $before mais plus dans $after.
     *
     * @return array<string, int>
     */
    private function removedMarkup(string $before, string $after): array
    {
        $diff = [];
        $afterCounts = $this->markupCounts($after);
        foreach ($this->markupCounts($before) as $item => $count) {
            $lost = $count - ($afterCounts[$item] ?? 0);
            if ($lost > 0) {
                $diff[$item] = $lost;
            }
        }

        return $diff;
    }

    /** @return array<string, int> */
    private function markupCounts(string $html): array
    {
        $counts = [];
        preg_match_all('/<([a-zA-Z][a-zA-Z0-9]*)([^>]*)>/', $html, $matches, PREG_SET_ORDER);
        foreach ($matches as $m) {
            $tag = strtolower($m[1]);
            $counts[$tag] = ($counts[$tag] ?? 0) + 1;
            preg_match_all('/([a-zA-Z_:][-a-zA-Z0-9_:.]*)\s*=/', $m[2], $attrs);
            foreach ($attrs[1] as $attr) {
                $key = $tag.'@'.strtolower($attr);
                $counts[$key] = ($counts[$key] ?? 0) + 1;
            }
        }

        return $counts;
    }
}
