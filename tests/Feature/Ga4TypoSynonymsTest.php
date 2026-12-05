<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Modules\Catalog\Domain\Models\Product;
use App\Modules\Catalog\Domain\Models\Variant;
use App\Modules\Search\Application\SearchService;
use App\Modules\Search\Domain\Models\SearchSynonym;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** Fautes relevées dans les recherches réelles (GA4) : migration 2026_12_05_000200. */
class Ga4TypoSynonymsTest extends TestCase
{
    use RefreshDatabase;

    private const MIGRATION = 'database/migrations/modules/search/2026_12_05_000200_add_ga4_typo_synonyms.php';

    /** @return iterable<string, array{string, string}> */
    public static function typos(): iterable
    {
        yield 'neutrofena' => ['neutrofena', 'Neutrogena Pureté Pamplemousse Gel Nettoyant'];
        yield 'la roche posey' => ['la roche Posey', 'La Roche Posay Eau Micellaire Ultra'];
        yield 'ictyqne' => ['Ictyqne', 'Ducray Ictyane Mains Abimees'];
    }

    #[DataProvider('typos')]
    public function test_real_typo_finds_the_product(string $query, string $expectedTitle): void
    {
        config(['scout.driver' => 'database']);
        foreach (['Neutrogena Pureté Pamplemousse Gel Nettoyant', 'La Roche Posay Eau Micellaire Ultra', 'Ducray Ictyane Mains Abimees'] as $i => $title) {
            $product = Product::create([
                'origin' => 'backoffice', 'canonical_path' => '/produits/'.Str::slug($title), 'slug' => Str::slug($title),
                'title' => $title, 'status' => 'published', 'published_at' => now(),
            ]);
            Variant::create(['product_id' => $product->id, 'sku' => 'GA4-'.$i, 'price_minor' => 5000, 'currency_code' => 'XAF', 'is_default' => true, 'status' => 'active']);
        }

        $this->assertSame([$expectedTitle], app(SearchService::class)->search($query)->pluck('title')->all());
    }

    public function test_existing_admin_group_is_completed_never_overwritten_and_restored_on_rollback(): void
    {
        $this->assertSame(['neutrofena'], SearchSynonym::where('term', 'neutrogena')->value('synonyms'));

        SearchSynonym::query()->delete();
        SearchSynonym::create(['term' => 'posay', 'synonyms' => ['posai']]);
        $migration = require base_path(self::MIGRATION);

        $migration->up();
        $migration->up();
        $this->assertSame(['posai', 'posey'], SearchSynonym::where('term', 'posay')->value('synonyms'));
        $this->assertSame(['ictyqne'], SearchSynonym::where('term', 'ictyane')->value('synonyms'));

        $migration->down();
        $this->assertSame(['posai'], SearchSynonym::where('term', 'posay')->value('synonyms'));
        $this->assertFalse(SearchSynonym::where('term', 'neutrogena')->exists());
        $this->assertFalse(SearchSynonym::where('term', 'ictyane')->exists());
    }
}
