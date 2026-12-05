<?php

declare(strict_types=1);

namespace App\Modules\Search\Application;

use App\Modules\Catalog\Domain\Models\Product;
use App\Modules\Observability\Application\DomainEventRecorder;
use App\Modules\Search\Domain\Events\SearchReturnedNoResults;
use App\Modules\Search\Domain\Models\SearchLog;
use App\Modules\Search\Domain\Models\SearchSynonym;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class SearchService
{
    public function __construct(private DomainEventRecorder $events) {}

    public function normalizeQuery(string $query): string
    {
        $q = Str::lower(trim($query));
        $q = iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $q) ?: $q;

        return preg_replace('/\s+/', ' ', $q) ?? $q;
    }

    /** Longueur maximale d'une requête (les colonnes de journalisation font 255 caractères). */
    public const MAX_QUERY_LENGTH = 100;

    /** Mots vides français ignorés dans la recherche SQL (« côtes du rhône » → côtes, rhône). */
    private const STOPWORDS = ['le', 'la', 'les', 'l', 'de', 'du', 'des', 'd', 'un', 'une', 'et', 'a', 'au', 'aux', 'en', 'pour', 'avec'];

    /** Caractères accentués → non accentués (même longueur, pour TRANSLATE en PostgreSQL). */
    private const ACCENTS_FROM = 'àâäáãåçéèêëíìîïñóòôöõúùûüýÿ';

    private const ACCENTS_TO = 'aaaaaaceeeeiiiinooooouuuuyy';

    /** @var array<int, true> connexions SQLite sur lesquelles la fonction de normalisation est enregistrée */
    private static array $sqliteFunctionRegistered = [];

    /** La dernière recherche a dû assouplir la correspondance (voir relaxedSearch). */
    private bool $lastSearchRelaxed = false;

    /** @return Collection<int, Product> */
    public function search(string $query, int $limit = 24): Collection
    {
        $this->lastSearchRelaxed = false;
        $query = mb_substr(trim($query), 0, self::MAX_QUERY_LENGTH);
        if ($query === '') {
            return Product::query()->whereRaw('1=0')->get();
        }

        if (config('scout.driver') === 'meilisearch') {
            try {
                return Product::search($query)
                    ->where('status', 'published')
                    ->take($limit)
                    ->get()
                    ->load(['brand', 'variants.images', 'images']);
            } catch (\Throwable $e) {
                // SRCH-01 : la bascule vers SQL n'est plus silencieuse (log + compteur journalier).
                $this->reportMeilisearchFallback($e);
            }
        }

        return $this->databaseSearch($query, $limit);
    }

    /**
     * Vrai si aucun produit ne contenait tous les mots de la dernière recherche : les résultats
     * sont alors les produits les plus proches (voir relaxedSearch).
     */
    public function lastSearchWasRelaxed(): bool
    {
        return $this->lastSearchRelaxed;
    }

    /**
     * Recherche SQL de secours (et moteur principal quand SCOUT_DRIVER=database, cas de la prod).
     *
     * Chaque mot de la requête (hors mots vides) doit apparaître, insensible à la casse et aux
     * accents, dans le titre, la marque, une catégorie, une référence (SKU), la fiche produit
     * ou la description ; chaque mot est élargi à ses synonymes. Les jokers SQL sont échappés.
     * Si aucun produit ne contient tous les mots, la recherche est assouplie (relaxedSearch).
     *
     * @return Collection<int, Product>
     */
    private function databaseSearch(string $query, int $limit): Collection
    {
        $terms = $this->terms($query);
        if ($terms === []) {
            return Product::query()->whereRaw('1=0')->get();
        }

        $builder = Product::published()->with(['brand', 'variants.images', 'images']);
        foreach ($terms as $term) {
            $this->whereMatches($builder, $term);
        }
        $results = $this->orderByRelevance($builder, $terms)->limit($limit)->get();

        if ($results->isNotEmpty() || count($terms) < 2) {
            return $results;
        }

        return $this->relaxedSearch($terms, $limit);
    }

    /**
     * Aucun produit ne contient tous les mots (« neutrogena crème pour le visage », « crème
     * contre boutons ») : produits qui en contiennent au moins la moitié, classés par nombre
     * de mots trouvés, puis par pertinence. Même correspondance que la recherche stricte, une
     * requête par mot, seulement dans ce cas.
     *
     * @param  list<string>  $terms
     * @return Collection<int, Product>
     */
    private function relaxedSearch(array $terms, int $limit): Collection
    {
        /** @var array<int, int> $matched identifiant produit => nombre de mots trouvés */
        $matched = [];
        foreach ($terms as $term) {
            foreach ($this->whereMatches(Product::published(), $term)->pluck('products.id') as $id) {
                $matched[(int) $id] = ($matched[(int) $id] ?? 0) + 1;
            }
        }

        $minimum = (int) ceil(count($terms) / 2);
        $matched = array_filter($matched, fn (int $count) => $count >= $minimum);
        if ($matched === []) {
            return Product::query()->whereRaw('1=0')->get();
        }

        // Ordre de pertinence calculé en SQL, puis tri stable par nombre de mots trouvés.
        $ids = $this->orderByRelevance(Product::published()->whereKey(array_keys($matched)), $terms)
            ->pluck('products.id')
            ->map(fn ($id) => (int) $id)
            ->sortByDesc(fn (int $id) => $matched[$id])
            ->take($limit)
            ->values()
            ->all();
        $position = array_flip($ids);

        $this->lastSearchRelaxed = true;

        return Product::query()
            ->with(['brand', 'variants.images', 'images'])
            ->whereKey($ids)
            ->get()
            ->sortBy(fn (Product $product) => $position[$product->id])
            ->values();
    }

    /**
     * Le mot, ou l'un de ses synonymes, apparaît dans le titre, la marque, une catégorie, une
     * référence (SKU), la fiche produit ou la description.
     *
     * @param  Builder<Product>  $builder
     * @return Builder<Product>
     */
    private function whereMatches(Builder $builder, string $term): Builder
    {
        $title = $this->normalized('products.title');
        $alternatives = array_values(array_unique(array_map(
            fn (string $alternative) => self::stem($alternative),
            $this->withSynonyms($term),
        )));

        return $builder->where(function (Builder $match) use ($alternatives, $title) {
            foreach ($alternatives as $alternative) {
                $like = '%'.$this->escapeLike($alternative).'%';

                $match->orWhereRaw("{$title} LIKE ? ESCAPE '!'", [$like])
                    ->orWhereRaw($this->normalized('products.meta_title')." LIKE ? ESCAPE '!'", [$like])
                    ->orWhereHas('brand', fn (Builder $q) => $q->whereRaw($this->normalized('brands.name')." LIKE ? ESCAPE '!'", [$like]))
                    ->orWhereHas('categories', fn (Builder $q) => $q->whereRaw($this->normalized('categories.name')." LIKE ? ESCAPE '!'", [$like]))
                    ->orWhereHas('variants', fn (Builder $q) => $q->whereRaw("LOWER(variants.sku) LIKE ? ESCAPE '!'", [$like]));

                // Fiche produit et descriptions : seulement pour des mots d'au moins 3 lettres
                // (évite que « p » ou « br » correspondent aux balises HTML).
                if (mb_strlen($alternative) >= 3) {
                    $match->orWhereRaw($this->normalized($this->asText('products.specifications'))." LIKE ? ESCAPE '!'", [$like])
                        ->orWhereRaw($this->normalized('products.short_description_html')." LIKE ? ESCAPE '!'", [$like])
                        ->orWhereRaw($this->normalized('products.description_html')." LIKE ? ESCAPE '!'", [$like]);
                }
            }
        });
    }

    /**
     * Pertinence : requête complète dans le titre, puis premier mot dans le titre, puis mise
     * en avant, puis ordre alphabétique.
     *
     * @param  Builder<Product>  $builder
     * @param  list<string>  $terms
     * @return Builder<Product>
     */
    private function orderByRelevance(Builder $builder, array $terms): Builder
    {
        $title = $this->normalized('products.title');
        $stems = array_map(fn (string $term) => self::stem($term), $terms);
        $fullLike = '%'.$this->escapeLike(implode(' ', $stems)).'%';
        $firstLike = '%'.$this->escapeLike($stems[0]).'%';

        return $builder
            ->orderByRaw("CASE WHEN {$title} LIKE ? ESCAPE '!' THEN 0 WHEN {$title} LIKE ? ESCAPE '!' THEN 1 ELSE 2 END", [$fullLike, $firstLike])
            ->orderByDesc('featured')
            ->orderBy('title');
    }

    /** Minuscules sans accents (« Moët » → « moet », « Côtes » → « cotes »). */
    public static function normalizeText(string $text): string
    {
        return Str::lower(Str::ascii($text));
    }

    /**
     * Mots normalisés, sans mots vides, 6 au maximum.
     *
     * Apostrophes et traits d'union séparent les mots (« l'oréal » → oreal, « johnson's » →
     * johnson, « après-rasage » → apres, rasage) ; les lettres isolées issues de l'élision
     * (l, d, s…) sont ignorées, les chiffres isolés conservés (« taille 1 »).
     *
     * @return list<string>
     */
    private function terms(string $query): array
    {
        $words = preg_split("/[\\s,;\\/'’\\-]+/u", self::normalizeText($query)) ?: [];
        $words = array_filter(
            array_map(fn (string $w) => trim($w, " \t\n\r\0\x0B.\"()"), $words),
            fn (string $w) => $w !== ''
                && ! in_array($w, self::STOPWORDS, true)
                && (mb_strlen($w) > 1 || ctype_digit($w)),
        );

        return array_slice(array_values(array_unique($words)), 0, 6);
    }

    /**
     * Pluriel français réduit au singulier pour la comparaison (« couches » → couche,
     * « cheveux » → cheveu). La forme obtenue est un préfixe du mot : le LIKE trouve donc
     * toujours le mot saisi, et en plus son singulier. Mots courts (≤ 4 lettres) et
     * finales en « ss » inchangés (« gras », « très », « express »).
     */
    public static function stem(string $word): string
    {
        if (mb_strlen($word) < 5 || str_ends_with($word, 'ss')) {
            return $word;
        }

        return (str_ends_with($word, 's') || str_ends_with($word, 'x')) ? mb_substr($word, 0, -1) : $word;
    }

    /** @return list<string> le mot et ses synonymes (table search_synonyms, dans les deux sens, pluriels compris) */
    private function withSynonyms(string $term): array
    {
        $alternatives = [$term];
        foreach ($this->synonymGroups() as $group) {
            if (in_array(self::stem($term), array_map(fn (string $w) => self::stem($w), $group), true)) {
                $alternatives = array_merge($alternatives, $group);
            }
        }

        return array_values(array_unique($alternatives));
    }

    /** @return list<list<string>> */
    private function synonymGroups(): array
    {
        return once(fn () => SearchSynonym::query()->get(['term', 'synonyms'])
            ->map(fn (SearchSynonym $s) => array_values(array_unique(array_map(
                fn ($w) => self::normalizeText((string) $w),
                array_merge([$s->term], (array) $s->synonyms),
            ))))
            ->all());
    }

    private function escapeLike(string $value): string
    {
        return str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $value);
    }

    /**
     * Expression SQL : colonne en minuscules, sans accents ni apostrophes, selon le moteur
     * (« L'Oréal » → loreal, trouvé par « loreal » comme par « l'oréal »).
     */
    private function normalized(string $column): string
    {
        return match (DB::connection()->getDriverName()) {
            // TRANSLATE supprime les caractères de la source sans équivalent dans la cible : ' et ’.
            'pgsql' => sprintf("TRANSLATE(LOWER(COALESCE(%s, '')), '%s''’', '%s')", $column, self::ACCENTS_FROM, self::ACCENTS_TO),
            // MySQL : LIKE suit la collation (utf8mb4_unicode_ci), déjà insensible aux accents.
            'mysql', 'mariadb' => sprintf("REPLACE(REPLACE(LOWER(COALESCE(%s, '')), '''', ''), '’', '')", $column),
            'sqlite' => $this->sqliteNormalized($column),
            default => sprintf("LOWER(COALESCE(%s, ''))", $column),
        };
    }

    private function asText(string $column): string
    {
        return DB::connection()->getDriverName() === 'pgsql' ? "CAST({$column} AS TEXT)" : $column;
    }

    /** SQLite n'a pas de fonction de suppression des accents : on enregistre la nôtre. */
    private function sqliteNormalized(string $column): string
    {
        $pdo = DB::connection()->getPdo();
        $key = spl_object_id($pdo);
        if (! isset(self::$sqliteFunctionRegistered[$key])) {
            $fn = fn ($value) => $value === null ? '' : str_replace(["'", '’'], '', self::normalizeText((string) $value));
            method_exists($pdo, 'createFunction')
                ? $pdo->createFunction('sharky_normalize', $fn, 1)
                : $pdo->sqliteCreateFunction('sharky_normalize', $fn, 1);
            self::$sqliteFunctionRegistered[$key] = true;
        }

        return "sharky_normalize({$column})";
    }

    private function reportMeilisearchFallback(\Throwable $e): void
    {
        $key = 'search:meilisearch_fallbacks:'.now()->format('Y-m-d');
        Cache::add($key, 0, now()->addDays(8));
        Cache::increment($key);

        Log::warning('Meilisearch indisponible : bascule sur la recherche SQL.', [
            'exception' => $e::class,
            'message' => $e->getMessage(),
        ]);
    }

    /** Nombre de bascules Meilisearch → SQL du jour (exposé par search:health). */
    public static function fallbackCountToday(): int
    {
        return (int) Cache::get('search:meilisearch_fallbacks:'.now()->format('Y-m-d'), 0);
    }

    public function logSearch(
        string $query,
        int $hitsCount,
        ?string $sessionId = null,
        ?int $durationMs = null,
    ): SearchLog {
        $normalized = $this->normalizeQuery($query);

        $log = SearchLog::create([
            'session_id' => $sessionId,
            'query' => $query,
            'query_normalized' => $normalized,
            'hits_count' => $hitsCount,
            'duration_ms' => $durationMs,
            'occurred_at' => now(),
        ]);

        $this->events->record(
            aggregateType: 'search',
            aggregateId: (string) $log->id,
            type: $hitsCount === 0 ? 'SearchReturnedZeroResults' : 'SearchPerformed',
            payload: [
                'query' => $query,
                'query_normalized' => $normalized,
                'hits_count' => $hitsCount,
            ],
            metadata: ['session_id' => $sessionId],
        );

        if ($hitsCount === 0) {
            // ARCH-01 : Search publie un événement ; Demand s'y abonne (pas d'appel direct).
            event(new SearchReturnedNoResults($log));
        }

        return $log;
    }
}
