<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Modules\Catalog\Domain\Models\Brand;
use App\Modules\Catalog\Domain\Models\Category;
use App\Modules\Catalog\Domain\Models\Product;
use App\Modules\Catalog\Domain\Models\Variant;
use App\Modules\Search\Application\SearchService;
use App\Modules\Search\Domain\Models\SearchLog;
use App\Modules\Search\Domain\Models\SearchSynonym;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * SRCH-01 / SRCH-02 : recherche SQL (moteur de prod) adaptée aux usages locaux,
 * observabilité des bascules Meilisearch, robustesse de la page publique.
 */
class SearchRelevanceTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['scout.driver' => 'database']);

        $champagnes = Category::create(['name' => 'Champagnes', 'slug' => 'champagnes']);
        $rouges = Category::create(['name' => 'Vins rouges', 'slug' => 'vins-rouges']);
        $roses = Category::create(['name' => 'Vins rosés', 'slug' => 'vins-roses']);

        $this->product('Moët & Chandon Impérial Brut', 'NV-MOET-IMPERIAL', $champagnes, brand: 'Moët & Chandon');
        $this->product('Château Margaux Grand Vin', '2017-MARGAUX', $rouges, specs: ['region' => 'Bordeaux', 'cepage' => 'Cabernet Sauvignon, Merlot']);
        $this->product('E. Guigal Côtes du Rhône Rouge', '2020-GUIGAL-CDR', $rouges);
        $this->product('Miraval Rosé', '2023-MIRAVAL', $roses);
        $this->product("Graham's 10 Year Old Tawny Port", 'NV-GRAHAMS-10', null);
        $this->product("Château d'Esclans Whispering Angel", 'ROSE-WA-2023', $roses, brand: "Château d'Esclans");
        $this->product('Veuve Clicquot Yellow Label', 'NV-VEUVE-CLICQUOT', $champagnes, brand: 'Veuve Clicquot');
    }

    /** @return iterable<string, array{string, string}> */
    public static function cases(): iterable
    {
        yield 'marque sans accent' => ['moet', 'Moët & Chandon Impérial Brut'];
        yield 'plusieurs mots' => ['moet chandon brut', 'Moët & Chandon Impérial Brut'];
        yield 'sans accent' => ['chateau margaux', 'Château Margaux Grand Vin'];
        yield 'mot vide ignoré' => ['cotes du rhone', 'E. Guigal Côtes du Rhône Rouge'];
        yield 'accent dans le titre' => ['rose', 'Miraval Rosé'];
        yield 'catégorie au singulier' => ['vin rouge', 'Château Margaux Grand Vin'];
        yield 'majuscules' => ['CHAMPAGNE', 'Moët & Chandon Impérial Brut'];
        yield 'référence exacte' => ['2017-MARGAUX', 'Château Margaux Grand Vin'];
        yield 'référence partielle minuscule' => ['guigal-cdr', 'E. Guigal Côtes du Rhône Rouge'];
        yield 'région de la fiche' => ['bordeaux', 'Château Margaux Grand Vin'];
        yield 'cépage de la fiche' => ['merlot', 'Château Margaux Grand Vin'];
        yield 'pluriel + accent' => ['chateaux margaux', 'Château Margaux Grand Vin'];
        yield 'pluriel' => ['whispering angels', "Château d'Esclans Whispering Angel"];
        yield 'marque sans apostrophe' => ['chateau desclans', "Château d'Esclans Whispering Angel"];
        yield 'apostrophe typographique' => ['château d’esclans', "Château d'Esclans Whispering Angel"];
        yield 'trait d\'union dans la requête' => ['cotes-du-rhone', 'E. Guigal Côtes du Rhône Rouge'];
        yield 'faute de frappe sur une maison (synonyme)' => ['veuve cliquot', 'Veuve Clicquot Yellow Label'];
    }

    #[DataProvider('cases')]
    public function test_finds_expected_product(string $query, string $expectedTitle): void
    {
        $titles = app(SearchService::class)->search($query)->pluck('title')->all();

        $this->assertContains($expectedTitle, $titles);
    }

    public function test_synonyms_apply_to_sql_search_in_both_directions(): void
    {
        $this->assertNotContains("Graham's 10 Year Old Tawny Port", app(SearchService::class)->search('porto')->pluck('title')->all());

        SearchSynonym::create(['term' => 'porto', 'synonyms' => ['port']]);

        $this->assertContains("Graham's 10 Year Old Tawny Port", app(SearchService::class)->search('porto')->pluck('title')->all());
    }

    public function test_sql_wildcards_are_escaped(): void
    {
        $this->assertCount(0, app(SearchService::class)->search('%'));
        $this->assertCount(0, app(SearchService::class)->search('_'));
    }

    public function test_plural_reduction_keeps_short_words_and_double_s(): void
    {
        $this->assertSame('chateau', SearchService::stem('chateaux'));
        $this->assertSame('riesling', SearchService::stem('rieslings'));
        $this->assertSame('gras', SearchService::stem('gras'));
        $this->assertSame('doux', SearchService::stem('doux'));
        $this->assertSame('express', SearchService::stem('express'));
    }

    public function test_synonyms_match_plural_forms(): void
    {
        SearchSynonym::create(['term' => 'porto', 'synonyms' => ['port']]);

        $this->assertContains("Graham's 10 Year Old Tawny Port", app(SearchService::class)->search('portos')->pluck('title')->all());
    }

    public function test_search_is_relaxed_when_no_product_contains_every_word(): void
    {
        $search = app(SearchService::class);

        // Aucun champagne rosé au catalogue de test : avant, aucun résultat.
        $titles = $search->search('champagne brut rose')->pluck('title')->all();

        $this->assertTrue($search->lastSearchWasRelaxed());
        // Au moins 2 mots sur 3 : le Moët (champagne + brut) passe, le Miraval (rosé seul) non.
        $this->assertSame(['Moët & Chandon Impérial Brut'], array_slice($titles, 0, 1));
        $this->assertNotContains('Miraval Rosé', $titles);
    }

    public function test_strict_matches_and_single_words_are_never_relaxed(): void
    {
        $search = app(SearchService::class);

        $this->assertSame(['Moët & Chandon Impérial Brut'], $search->search('moet chandon brut')->pluck('title')->all());
        $this->assertFalse($search->lastSearchWasRelaxed());

        $this->assertCount(0, $search->search('supernatural'));
        $this->assertFalse($search->lastSearchWasRelaxed());

        $this->assertCount(0, $search->search('moet zzzz yyyy'));
        $this->assertFalse($search->lastSearchWasRelaxed());
    }

    public function test_relaxed_search_page_says_so_and_stays_a_zero_result_search_in_the_logs(): void
    {
        $this->get('/recherche?q='.urlencode('champagne brut rose'))
            ->assertOk()
            ->assertSee('Aucun produit ne contient tous les mots')
            ->assertSee('Moët &amp; Chandon Impérial Brut', false);

        $this->assertSame(0, SearchLog::query()->where('query', 'champagne brut rose')->value('hits_count'));
    }

    public function test_title_matches_rank_before_description_matches(): void
    {
        $other = Product::query()->where('title', 'Miraval Rosé')->firstOrFail();
        $other->update(['description_html' => '<p>Parfait avant un Château Margaux.</p>']);

        $titles = app(SearchService::class)->search('margaux')->pluck('title')->all();

        $this->assertSame('Château Margaux Grand Vin', $titles[0]);
    }

    public function test_unpublished_products_are_never_returned(): void
    {
        Product::query()->where('title', 'Miraval Rosé')->update(['status' => 'draft']);

        $this->assertNotContains('Miraval Rosé', app(SearchService::class)->search('miraval')->pluck('title')->all());
    }

    public function test_very_long_query_is_truncated_instead_of_failing(): void
    {
        $this->get(route('search', ['q' => str_repeat('chateau ', 80)]))->assertOk();

        $this->assertLessThanOrEqual(SearchService::MAX_QUERY_LENGTH, mb_strlen((string) SearchLog::query()->value('query')));
    }

    public function test_bot_searches_are_not_logged(): void
    {
        $this->withHeader('User-Agent', 'Mozilla/5.0 (compatible; Googlebot/2.1)')->get('/recherche?q=introuvable')->assertOk();

        $this->assertSame(0, SearchLog::count());
        $this->assertDatabaseCount('demand_signals', 0);
    }

    public function test_meilisearch_outage_falls_back_to_sql_visibly(): void
    {
        config(['scout.driver' => 'meilisearch', 'scout.meilisearch.host' => 'http://127.0.0.1:1']);
        Log::spy();

        $titles = app(SearchService::class)->search('margaux')->pluck('title')->all();

        $this->assertContains('Château Margaux Grand Vin', $titles, 'la recherche continue de répondre');
        $this->assertSame(1, SearchService::fallbackCountToday());
        Log::shouldHaveReceived('warning')->withArgs(fn ($message) => str_contains($message, 'Meilisearch indisponible'))->once();
    }

    public function test_search_health_reports_failure_when_meilisearch_is_down(): void
    {
        config(['scout.driver' => 'meilisearch', 'scout.meilisearch.host' => 'http://127.0.0.1:1']);

        $this->artisan('search:health')->assertFailed();
    }

    public function test_search_health_explains_sql_mode(): void
    {
        Cache::flush();

        $this->artisan('search:health')
            ->expectsOutputToContain('recherche passe par SQL')
            ->assertSuccessful();
    }

    public function test_suggest_endpoint_is_rate_limited(): void
    {
        for ($i = 0; $i < 120; $i++) {
            $this->get('/recherche/suggest?q=mo');
        }

        $this->get('/recherche/suggest?q=mo')->assertStatus(429);
    }

    /** @param  array<string, string>  $specs */
    private function product(string $title, string $sku, ?Category $category, ?string $brand = null, array $specs = []): Product
    {
        $slug = Str::slug($title);
        $product = Product::create([
            'origin' => 'backoffice',
            'canonical_path' => '/produits/'.$slug,
            'slug' => $slug,
            'title' => $title,
            'status' => 'published',
            'published_at' => now(),
            'brand_id' => $brand ? Brand::create(['name' => $brand, 'slug' => Str::slug($brand)])->id : null,
            'specifications' => $specs ?: null,
        ]);
        if ($category) {
            $product->categories()->attach($category->id);
        }
        Variant::create([
            'product_id' => $product->id, 'sku' => $sku, 'price_minor' => 10000,
            'currency_code' => 'XAF', 'is_default' => true, 'status' => 'active',
        ]);

        return $product;
    }
}
