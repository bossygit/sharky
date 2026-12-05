<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Modules\Search\Domain\Models\SearchSynonym;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TypoSynonymsMigrationTest extends TestCase
{
    use RefreshDatabase;

    private const MIGRATION = 'database/migrations/modules/search/2026_12_05_000100_add_typo_synonyms.php';

    public function test_brand_typos_are_installed(): void
    {
        $this->assertSame(['maybeline'], SearchSynonym::where('term', 'maybelline')->value('synonyms'));
        $this->assertSame(['cliquot'], SearchSynonym::where('term', 'clicquot')->value('synonyms'));
    }

    public function test_existing_admin_group_is_completed_never_overwritten_and_restored_on_rollback(): void
    {
        SearchSynonym::query()->delete();
        SearchSynonym::create(['term' => 'maybelline', 'synonyms' => ['mabelline']]);
        $migration = require base_path(self::MIGRATION);

        $migration->up();
        $migration->up();
        $this->assertSame(['mabelline', 'maybeline'], SearchSynonym::where('term', 'maybelline')->value('synonyms'));
        $this->assertSame(['cliquot'], SearchSynonym::where('term', 'clicquot')->value('synonyms'));

        $migration->down();
        $this->assertSame(['mabelline'], SearchSynonym::where('term', 'maybelline')->value('synonyms'));
        $this->assertFalse(SearchSynonym::where('term', 'clicquot')->exists());
    }
}
