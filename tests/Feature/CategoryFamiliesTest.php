<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Modules\Catalog\Domain\Models\Category;
use App\Modules\Catalog\Domain\Models\Product;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Rayons regroupés en familles : pages de famille et migration de regroupement. */
class CategoryFamiliesTest extends TestCase
{
    use RefreshDatabase;

    private const MIGRATION = 'migrations/modules/catalog/2026_12_22_000100_group_categories_into_families.php';

    /** Les 47 rayons en ligne le 22/12/2026. */
    private const LIVE_SLUGS = [
        'baume', 'beaute', 'bebe', 'bebe-creme', 'bebe-eau', 'bebe-gel', 'bebe-huile', 'bebe-lait', 'bebe-poudre',
        'bebe-savon', 'bebe-shampoing', 'bouton-et-acne', 'cheveux', 'covid', 'creme', 'demaquillant', 'demelant',
        'deodorants-et-parfums', 'dessert', 'eau', 'farine', 'fluide', 'gel', 'glycerine', 'huile', 'huile-essentielle',
        'hygiene', 'hygiene-intime-et-corporelle', 'lait', 'lingette', 'lotion', 'masque', 'peau', 'produit-laitier',
        'protection-soleil', 'rasage', 'repas', 'sante-et-bien-etre', 'savon', 'serum', 'sexualite', 'shampoing',
        'stick-levres', 'sucette-tetine-et-biberon', 'the', 'vernis', 'visage',
    ];

    public function test_family_page_lists_products_of_its_aisles_once(): void
    {
        $family = Category::create(['name' => 'Visage', 'slug' => 'visage']);
        $serum = Category::create(['name' => 'Sérum', 'slug' => 'serum', 'parent_id' => $family->id]);
        $other = Category::create(['name' => 'Cheveux', 'slug' => 'cheveux']);
        $this->product('masque-argile', 'Masque argile', [$family->id]);
        $this->product('serum-carotte', 'Sérum carotte', [$serum->id, $family->id]);
        $this->product('shampoing-doux', 'Shampoing doux', [$other->id]);

        $this->get('/product/visage')->assertOk()
            ->assertSee('Masque argile')->assertSee('Sérum carotte')->assertDontSee('Shampoing doux')
            ->assertSee('2 produits')
            ->assertSee('<li><a href="/product/serum">Sérum</a></li>', false);

        $this->get('/product/serum')->assertOk()
            ->assertSee('<li><a href="/product/visage">Visage</a></li>', false)
            ->assertDontSee('Masque argile')
            ->assertSee('1 produit');
    }

    public function test_migration_groups_every_live_aisle_into_eight_families_and_is_reversible(): void
    {
        foreach (self::LIVE_SLUGS as $slug) {
            Category::create(['name' => $slug, 'slug' => $slug]);
        }
        $migration = require database_path(self::MIGRATION);

        $migration->up();

        $this->assertSame(
            ['visage', 'peau', 'cheveux', 'hygiene', 'bebe', 'alimentation-bebe', 'beaute', 'sante-et-bien-etre'],
            Category::whereNull('parent_id')->orderBy('sort_order')->pluck('slug')->all(),
        );
        $this->assertSame(48, Category::count(), 'une seule famille créée, aucun rayon supprimé');

        $migration->down();

        $this->assertEqualsCanonicalizing(self::LIVE_SLUGS, Category::whereNull('parent_id')->where('sort_order', 0)->pluck('slug')->all());
        $this->assertSame(47, Category::count());
    }

    public function test_migration_keeps_an_aisle_already_filed_in_the_admin(): void
    {
        $hair = Category::create(['name' => 'Cheveux', 'slug' => 'cheveux']);
        $face = Category::create(['name' => 'Visage', 'slug' => 'visage']);
        $mask = Category::create(['name' => 'Masque', 'slug' => 'masque', 'parent_id' => $face->id]);

        (require database_path(self::MIGRATION))->up();

        $this->assertSame($face->id, $mask->fresh()->parent_id);
        $this->assertNull($hair->fresh()->parent_id);
        $this->assertFalse(Category::where('slug', 'alimentation-bebe')->exists());
    }

    /** @param list<int> $categoryIds */
    private function product(string $slug, string $title, array $categoryIds): void
    {
        Product::create([
            'origin' => 'backoffice', 'canonical_path' => '/produits/'.$slug, 'slug' => $slug,
            'title' => $title, 'status' => 'published', 'published_at' => now(),
        ])->categories()->attach($categoryIds);
    }
}
