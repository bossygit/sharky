<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Catalog\Domain\Models\Brand;
use App\Modules\Catalog\Domain\Models\Category;
use App\Modules\Catalog\Domain\Models\Product;
use App\Modules\Catalog\Domain\Models\Variant;
use App\Modules\Catalog\Domain\Services\ProductHtmlSanitizer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * SEC-03 : XSS stockée via les descriptions HTML et le JSON-LD.
 */
class ProductHtmlSanitizationTest extends TestCase
{
    use RefreshDatabase;

    /** @return iterable<string, array{string, string}> */
    public static function attacks(): iterable
    {
        yield 'script' => ['<p>ok</p><script>alert(1)</script>', '<script'];
        yield 'onerror' => ['<img src="https://x.test/a.png" onerror="alert(1)">', 'onerror'];
        yield 'javascript href' => ['<a href="javascript:alert(1)">clic</a>', 'javascript:'];
        yield 'iframe' => ['<iframe src="https://evil.test"></iframe>', '<iframe'];
        yield 'style attribute' => ['<p style="position:fixed;top:0">x</p>', 'style='];
        yield 'svg onload' => ['<svg onload="alert(1)"></svg>', 'onload'];
        yield 'form' => ['<form action="https://evil.test"><input name="pin"></form>', '<form'];
        yield 'data uri image' => ['<img src="data:text/html;base64,PHNjcmlwdD4=">', 'data:'];
        yield 'encoded javascript' => ['<a href="&#106;avascript:alert(1)">x</a>', 'avascript:'];
    }

    #[DataProvider('attacks')]
    public function test_sanitizer_removes_attack_vectors(string $html, string $forbidden): void
    {
        $clean = app(ProductHtmlSanitizer::class)->sanitize($html);

        $this->assertStringNotContainsStringIgnoringCase($forbidden, (string) $clean);
    }

    public function test_sanitizer_preserves_legitimate_product_formatting(): void
    {
        $html = '<h2>Notes</h2><p>Un vin <strong>ample</strong> et <em>fruité</em>.<br>Servir frais.</p>'
            .'<ul><li>Cépage : merlot</li><li>Garde : 10 ans</li></ul>'
            .'<table><tr><th>Degré</th><td>13,5 %</td></tr></table>';

        $clean = app(ProductHtmlSanitizer::class)->sanitize($html);

        foreach (['<h2>Notes</h2>', '<strong>ample</strong>', '<em>fruité</em>', '<br />', '<ul>', '<li>Cépage : merlot</li>', '<th>Degré</th>', '<td>13,5 %</td>'] as $fragment) {
            $this->assertStringContainsString($fragment, (string) $clean);
        }
    }

    public function test_drupal_style_markup_is_kept(): void
    {
        $html = '<p><span>Shampooing doux</span></p><h4>Conseils</h4><ul><li>Appliquer</li></ul>';

        $this->assertSame($html, app(ProductHtmlSanitizer::class)->sanitize($html));
    }

    public function test_links_are_kept_with_safe_rel(): void
    {
        $clean = (string) app(ProductHtmlSanitizer::class)->sanitize('<a href="https://nasande.test/fiche">fiche</a>');

        $this->assertStringContainsString('href="https://nasande.test/fiche"', $clean);
        $this->assertStringContainsString('rel="noopener noreferrer nofollow"', $clean);
    }

    public function test_h1_text_is_kept_but_tag_is_removed(): void
    {
        $clean = (string) app(ProductHtmlSanitizer::class)->sanitize('<h1>Grand titre</h1>');

        $this->assertStringNotContainsString('<h1', $clean);
        $this->assertStringContainsString('Grand titre', $clean);
    }

    public function test_html_is_sanitized_when_saved_through_admin_form(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);

        $this->actingAs($admin)->post(route('admin.products.store'), [
            'title' => 'Vin piégé',
            'price_minor' => 10000,
            'description_html' => '<p>Bon</p><script>alert(1)</script>',
            'short_description_html' => '<img src="https://x.test/a.png" onerror="alert(1)">',
        ])->assertRedirect();

        $product = Product::firstOrFail();
        $this->assertStringNotContainsString('<script', (string) $product->getRawOriginal('description_html'));
        $this->assertStringNotContainsString('onerror', (string) $product->getRawOriginal('short_description_html'));
    }

    public function test_unsafe_html_already_in_database_is_neutralized_on_render(): void
    {
        $product = $this->publishedProduct('vin-legacy');
        // Simule une donnée antérieure au correctif, écrite sans passer par Eloquent.
        DB::table('products')->where('id', $product->id)->update([
            'description_html' => '<p>Ancien</p><script>alert("xss")</script>',
            'short_description_html' => '<a href="javascript:alert(1)">voir</a>',
        ]);

        $html = $this->get('/produits/vin-legacy')->assertOk()->getContent();

        $this->assertStringNotContainsString('alert("xss")', $html);
        $this->assertStringNotContainsString('javascript:alert(1)', $html);
        $this->assertStringContainsString('Ancien', $html);
    }

    public function test_title_cannot_break_out_of_json_ld(): void
    {
        $this->publishedProduct('vin-titre', '</script><script>alert(1)</script>');

        $html = $this->get('/produits/vin-titre')->assertOk()->getContent();

        $this->assertStringNotContainsString('</script><script>alert(1)', $html);
    }

    public function test_audit_command_reports_altered_descriptions_without_writing(): void
    {
        $safe = $this->publishedProduct('vin-sain');
        $unsafe = $this->publishedProduct('vin-douteux');
        DB::table('products')->where('id', $safe->id)->update(['description_html' => '<p>Texte <strong>propre</strong></p>']);
        DB::table('products')->where('id', $unsafe->id)->update(['description_html' => '<p onclick="x()">Texte</p><script>y()</script>']);

        $this->artisan('catalog:audit-html')
            ->expectsOutputToContain('1 description(s) altérée(s)')
            ->assertSuccessful();

        // Lecture seule : la donnée brute est inchangée.
        $this->assertStringContainsString('<script>', (string) DB::table('products')->where('id', $unsafe->id)->value('description_html'));
    }

    public function test_brand_and_category_descriptions_are_sanitized_on_render(): void
    {
        $brand = Brand::create(['name' => 'Marque', 'slug' => 'marque']);
        $category = Category::create(['name' => 'Soins', 'slug' => 'soins']);
        DB::table('brands')->where('id', $brand->id)->update(['description' => '<p>Maison</p><script>alert("b")</script>']);
        DB::table('categories')->where('id', $category->id)->update(['description' => '<p>Rayon</p><img src=x onerror=alert("c")>']);

        $brandHtml = $this->get('/brand/marque')->assertOk()->getContent();
        $categoryHtml = $this->get('/product/soins')->assertOk()->getContent();

        $this->assertStringNotContainsString('alert("b")', $brandHtml);
        $this->assertStringContainsString('Maison', $brandHtml);
        $this->assertStringNotContainsString('onerror', $categoryHtml);
        $this->assertStringContainsString('Rayon', $categoryHtml);
    }

    private function publishedProduct(string $slug, string $title = 'Vin test'): Product
    {
        $product = Product::create([
            'uuid' => (string) Str::uuid(),
            'origin' => 'backoffice',
            'canonical_path' => '/produits/'.$slug,
            'slug' => $slug,
            'title' => $title,
            'status' => 'published',
            'published_at' => now(),
        ]);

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
