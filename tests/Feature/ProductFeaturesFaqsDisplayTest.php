<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Modules\Catalog\Domain\Models\Product;
use App\Modules\Catalog\Domain\Models\Variant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Points clés et FAQ (issus de l'enrichissement IA relu en admin) affichés sur la fiche produit :
 * points clés sous la description, FAQ en bas de page.
 */
class ProductFeaturesFaqsDisplayTest extends TestCase
{
    use RefreshDatabase;

    public function test_features_follow_the_description_and_faqs_close_the_page(): void
    {
        $this->publishedProduct('vichy-deo', [
            'description_html' => '<p>Déodorant anti-transpirant pour peaux sensibles.</p>',
            'features' => ['Anti-transpirant 48h', 'Peaux sensibles', 'Format 50 ml'],
            'faqs' => [
                ['q' => 'Est-il adapté aux peaux sensibles ?', 'a' => 'Oui, il est conçu pour les peaux sensibles.'],
                ['q' => 'Laisse-t-il des traces ?', 'a' => 'Non, il est invisible.'],
            ],
        ]);

        $response = $this->get('/produits/vichy-deo')->assertOk();
        $html = (string) $response->getContent();

        $response->assertSeeInOrder([
            'Déodorant anti-transpirant pour peaux sensibles.',
            'Points clés',
            'Anti-transpirant 48h', 'Peaux sensibles', 'Format 50 ml',
            '</article>',
            'Questions fréquentes',
            'Est-il adapté aux peaux sensibles ?', 'Oui, il est conçu pour les peaux sensibles.',
            'Laisse-t-il des traces ?', 'Non, il est invisible.',
        ], false);
        $this->assertSame(3, substr_count($this->section($html, 'product-features'), '<li>'), 'un élément de liste par point clé');
        $this->assertSame(2, substr_count($this->section($html, 'product-faq'), '<details>'), 'un accordéon par question');
    }

    public function test_product_without_features_or_faqs_shows_neither_block(): void
    {
        $this->publishedProduct('sans-enrichissement', ['description_html' => '<p>Texte.</p>']);

        $this->get('/produits/sans-enrichissement')->assertOk()
            ->assertDontSee('Points clés')
            ->assertDontSee('Questions fréquentes');
    }

    public function test_texts_are_escaped(): void
    {
        $this->publishedProduct('echappement', [
            'features' => ['<script>alert(1)</script>Doux'],
            'faqs' => [['q' => '<img src=x onerror=alert(2)>Question ?', 'a' => 'Réponse <b>simple</b>']],
        ]);

        $html = (string) $this->get('/produits/echappement')->assertOk()->getContent();

        $this->assertStringNotContainsString('<script>alert(1)', $html);
        $this->assertStringNotContainsString('<img src=x', $html);
        $this->assertStringContainsString('&lt;script&gt;alert(1)&lt;/script&gt;Doux', $html);
        $this->assertStringContainsString('Réponse &lt;b&gt;simple&lt;/b&gt;', $html);
    }

    public function test_malformed_values_are_skipped_without_breaking_the_page(): void
    {
        $product = $this->publishedProduct('donnees-abimees');
        // Données écrites sans Eloquent : JSON invalide enregistré tel quel depuis l'admin, entrées
        // vides ou incomplètes.
        DB::table('products')->where('id', $product->id)->update([
            'features' => json_encode(['  ', 'Sans parfum', 42, ['objet' => 'x'], 'Non raffiné ']),
            'faqs' => json_encode([['q' => 'Sans réponse ?'], ['a' => 'Sans question'], 'texte', ['q' => ' Complète ? ', 'a' => ' Oui. ']]),
        ]);

        $html = (string) $this->get('/produits/donnees-abimees')->assertOk()->getContent();

        $this->assertSame(['Sans parfum', 'Non raffiné'], $product->fresh()->displayFeatures());
        $this->assertSame([['q' => 'Complète ?', 'a' => 'Oui.']], $product->fresh()->displayFaqs());
        $this->assertSame(2, substr_count($this->section($html, 'product-features'), '<li>'));
        $this->assertSame(1, substr_count($this->section($html, 'product-faq'), '<details>'));
        $this->assertStringNotContainsString('Sans réponse ?', $html);
    }

    public function test_a_plain_string_saved_from_the_admin_shows_nothing(): void
    {
        $product = $this->publishedProduct('chaine-brute');
        // L'admin enregistre le texte brut quand le JSON saisi est invalide.
        DB::table('products')->where('id', $product->id)->update([
            'features' => json_encode('Doux, sans parfum'),
            'faqs' => json_encode('Q : ? R : !'),
        ]);

        $this->get('/produits/chaine-brute')->assertOk()
            ->assertDontSee('Points clés')
            ->assertDontSee('Questions fréquentes');
    }

    /** Contenu du bloc <section class="… $class"> de la page. */
    private function section(string $html, string $class): string
    {
        $this->assertSame(1, preg_match('#<section class="[^"]*\b'.$class.'\b[^"]*".*?</section>#s', $html, $m), "bloc $class introuvable");

        return $m[0];
    }

    /** @param  array<string, mixed>  $attributes */
    private function publishedProduct(string $slug, array $attributes = []): Product
    {
        $product = Product::create(array_merge([
            'uuid' => (string) Str::uuid(),
            'origin' => 'backoffice',
            'canonical_path' => '/produits/'.$slug,
            'slug' => $slug,
            'title' => 'Produit '.$slug,
            'status' => 'published',
            'published_at' => now(),
        ], $attributes));

        Variant::create([
            'product_id' => $product->id,
            'sku' => 'SKU-'.Str::upper(Str::random(6)),
            'price_minor' => 10000,
            'currency_code' => 'XAF',
            'is_default' => true,
            'status' => 'active',
        ]);

        return $product;
    }
}
