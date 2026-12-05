<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Catalog\Domain\Models\Product;
use App\Modules\Catalog\Domain\Models\Variant;
use App\Modules\Enrichment\Application\EnrichmentOrchestrator;
use App\Modules\Enrichment\Domain\Contracts\LLMClient;
use App\Modules\Enrichment\Domain\Contracts\LLMRequest;
use App\Modules\Enrichment\Domain\Contracts\LLMResponse;
use App\Modules\Enrichment\Domain\Models\EnrichmentJob;
use App\Modules\Enrichment\Domain\Services\AIContentValidator;
use App\Modules\Enrichment\Domain\Services\EnrichmentPromptBuilder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Le prix ne doit pas figurer dans les textes générés : il change, et le texte deviendrait faux.
 * Cas réels du 05/12/2026 : 4 fiches sur 5 citaient « Prix : … FCFA » dans les champs SEO.
 */
class EnrichmentNoPriceTest extends TestCase
{
    use RefreshDatabase;

    public function test_prompt_no_longer_gives_the_price_and_forbids_writing_one(): void
    {
        $product = new Product(['title' => 'Vagigel 35g']);
        $product->setRelation('brand', null);
        $product->setRelation('variants', new Collection([new Variant(['price_minor' => 2880, 'is_default' => true])]));
        $this->assertStringContainsString('FCFA', (string) $product->formattedPrice());

        $prompts = new EnrichmentPromptBuilder;
        $prompt = $prompts->build($product, []);

        $this->assertStringNotContainsString('PRIX', $prompt);
        $this->assertStringNotContainsString('FCFA', $prompt);
        $this->assertStringNotContainsString('XAF', $prompt);
        $this->assertStringContainsString('Aucun prix, montant, devise', $prompt);
        $this->assertStringContainsString("N'écris JAMAIS de prix", $prompts->systemPrompt());
        $this->assertStringNotContainsString('XAF', $prompts->systemPrompt());
    }

    /** @return iterable<string, array{string}> */
    public static function textsWithPrice(): iterable
    {
        yield 'titre réel (Vagigel)' => ['Vagigel 35g - Gel hydratant et lubrifiant intime - 2 880 FCFA'];
        yield 'description réelle (Mega Penis)' => ['Crème 75 ml de RUF. Prix : 12 125 FCFA au Congo.'];
        yield 'espace fine insécable (formatXaf)' => ["Savon surgras à 3\u{202F}900 FCFA"];
        yield 'entité HTML' => ['<p>Beurre de karité, 2&nbsp;700&nbsp;FCFA</p>'];
        yield 'F CFA' => ['Seulement 3 900 F CFA'];
        yield 'francs CFA' => ['5000 francs CFA le tube'];
        yield 'XAF après' => ['3900 XAF'];
        yield 'XAF avant' => ['XAF 3900'];
        yield 'euros (source française)' => ['Vendu 9,90 € en pharmacie'];
        yield 'euro avant' => ['€9.90'];
        yield 'en toutes lettres' => ['moins de 15 euros'];
        yield 'libellé Prix sans montant' => ['Prix : sur demande'];
    }

    #[DataProvider('textsWithPrice')]
    public function test_validator_flags_a_price(string $text): void
    {
        $issues = (new AIContentValidator)->validate(['meta_description' => $text]);

        $this->assertContains('Prix détecté dans meta_description : à retirer, le prix est affiché à part et peut changer.', $issues);
    }

    /** @return iterable<string, array{string}> */
    public static function textsWithoutPrice(): iterable
    {
        yield 'SPF' => ['Spray très haute protection SPF 50+'];
        yield 'contenance' => ['Tube de 75 ml, flacon de 100ml'];
        yield 'pH' => ['Solution lavante à pH 5,5'];
        yield 'pourcentage' => ['100% pur beurre de karité'];
        yield 'qualité-prix' => ['Un excellent rapport qualité-prix'];
        yield 'âge et formule' => ['Convient dès 3 ans, formule 2 en 1'];
        yield 'année puis « européenne »' => ['Édition 2024 européenne'];
        yield 'durée' => ['Protection 48h, livraison en 24 h à Brazzaville'];
    }

    #[DataProvider('textsWithoutPrice')]
    public function test_validator_ignores_numbers_that_are_not_prices(string $text): void
    {
        $issues = (new AIContentValidator)->validate(['meta_description' => $text]);

        $this->assertSame([], array_values(array_filter($issues, fn (string $i) => str_starts_with($i, 'Prix détecté'))));
    }

    public function test_validator_lists_every_field_with_a_price_including_nested_faqs(): void
    {
        $issues = (new AIContentValidator)->validate([
            'description_html' => '<p>Gel intime hydratant.</p>',
            'features' => ['Tube de 35 g', 'Prix : 2 880 FCFA'],
            'faqs' => [['q' => 'Combien coûte-t-il ?', 'a' => 'Il coûte 2 880 FCFA.']],
            'meta_title' => 'Vagigel 35g - 2 880 FCFA',
            'meta_description' => 'Gel hydratant et lubrifiant pour le confort intime au quotidien, en tube de 35 g.',
        ]);

        $this->assertContains('Prix détecté dans features, faqs, meta_title : à retirer, le prix est affiché à part et peut changer.', $issues);
    }

    public function test_a_price_written_by_the_model_is_shown_to_the_reviewer(): void
    {
        $this->app->instance(LLMClient::class, new class implements LLMClient
        {
            public function complete(LLMRequest $request): LLMResponse
            {
                return new LLMResponse(content: (string) json_encode([
                    'description_html' => '<p>Gel hydratant et lubrifiant pour le confort intime.</p>',
                    'features' => ['Gel hydratant', 'Gel lubrifiant', 'Tube de 35 g'],
                    'faqs' => [['q' => 'À quoi sert-il ?', 'a' => 'Au confort intime.']],
                    'meta_title' => 'Vagigel 35g - 2 880 FCFA',
                    'meta_description' => 'Vagigel 35g, gel hydratant et lubrifiant intime. Prix : 2 880 FCFA au Congo.',
                    'evidence' => [['field' => 'description_html', 'source_index' => 0, 'confidence' => 0.8]],
                ], JSON_UNESCAPED_UNICODE));
            }
        });
        $product = Product::create([
            'uuid' => (string) Str::uuid(),
            'origin' => 'backoffice',
            'canonical_path' => '/produits/vagigel-'.Str::random(6),
            'slug' => 'vagigel-'.Str::random(6),
            'title' => 'Vagigel 35g',
            'status' => 'published',
        ]);

        app(EnrichmentOrchestrator::class)->enqueue($product);

        $warning = 'Prix détecté dans meta_title, meta_description : à retirer, le prix est affiché à part et peut changer.';
        $job = EnrichmentJob::query()->where('product_id', $product->id)->firstOrFail();
        $this->assertSame('draft', $job->status);
        $this->assertStringContainsString($warning, (string) $job->error);

        $this->actingAs(User::factory()->create(['role' => 'admin']))
            ->get(route('admin.enrichment.show', $product))
            ->assertOk()
            ->assertSee($warning);
    }
}
