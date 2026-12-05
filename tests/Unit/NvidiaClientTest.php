<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Modules\Enrichment\Domain\Contracts\LLMClient;
use App\Modules\Enrichment\Domain\Contracts\LLMRequest;
use App\Modules\Enrichment\Infrastructure\LLM\NvidiaClient;
use Illuminate\Http\Client\Request;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\TestCase;

class NvidiaClientTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Sleep::fake();
        config([
            'enrichment.llm.nvidia.api_key' => 'nvapi-test',
            'enrichment.llm.nvidia.base_url' => 'https://integrate.api.nvidia.com/v1',
            'enrichment.llm.nvidia.model' => 'nvidia/nemotron-3.5-super-vl-120b-a12b',
            'enrichment.llm.nvidia.enable_thinking' => null,
        ]);
    }

    /** @return iterable<string, array{mixed, bool|null}> */
    public static function thinkingSettings(): iterable
    {
        yield 'non défini : rien envoyé' => [null, null];
        yield 'ligne vide : rien envoyé' => ['', null];
        yield 'valeur invalide : rien envoyé' => ['peut-etre', null];
        yield 'false (booléen du .env)' => [false, false];
        yield '« off »' => ['off', false];
        yield '« 0 »' => ['0', false];
        yield 'true' => [true, true];
    }

    #[DataProvider('thinkingSettings')]
    public function test_thinking_flag_is_sent_only_when_configured(mixed $setting, ?bool $expected): void
    {
        config(['enrichment.llm.nvidia.enable_thinking' => $setting]);
        Http::fake(['*' => Http::response($this->completion('{"ok":true}'))]);

        (new NvidiaClient)->complete(new LLMRequest(messages: [['role' => 'user', 'content' => 'test']]));

        Http::assertSent(function (Request $request) use ($expected) {
            $data = $request->data();

            return $expected === null
                ? ! array_key_exists('chat_template_kwargs', $data)
                : ($data['chat_template_kwargs'] ?? null) === ['enable_thinking' => $expected];
        });
    }

    public function test_empty_base_url_and_model_fall_back_to_defaults(): void
    {
        // Lignes vides du .env (« NVIDIA_BASE_URL= ») : chaîne vide, pas null.
        config(['enrichment.llm.nvidia.base_url' => '', 'enrichment.llm.nvidia.model' => '']);
        Http::fake(['*' => Http::response($this->completion('{"ok":true}'))]);

        $response = (new NvidiaClient)->complete(new LLMRequest(messages: [['role' => 'user', 'content' => 'test']]));

        $this->assertSame('{"ok":true}', $response->content);
        Http::assertSent(fn (Request $request) => $request->url() === 'https://integrate.api.nvidia.com/v1/chat/completions'
            && $request['model'] === 'nvidia/nemotron-3.5-super-vl-120b-a12b'
            && $request['response_format'] === ['type' => 'json_object']);
    }

    public function test_retries_follow_the_nvidia_setting_not_deepseek(): void
    {
        config(['enrichment.llm.nvidia.max_retries' => 1, 'enrichment.llm.deepseek.max_retries' => 5]);
        Http::fakeSequence()->push('trop de requêtes', 429)->push($this->completion('{"ok":true}'));

        $this->expectException(RequestException::class);

        (new NvidiaClient)->complete(new LLMRequest(messages: [['role' => 'user', 'content' => 'test']]));
    }

    public function test_rate_limited_call_is_retried(): void
    {
        config(['enrichment.llm.nvidia.max_retries' => 2]);
        Http::fakeSequence()->push('trop de requêtes', 429)->push($this->completion('{"ok":true}'));

        $response = (new NvidiaClient)->complete(new LLMRequest(messages: [['role' => 'user', 'content' => 'test']]));

        $this->assertSame('{"ok":true}', $response->content);
        Http::assertSentCount(2);
    }

    public function test_reasoning_that_exhausts_tokens_gives_an_explicit_error(): void
    {
        Http::fake(['*' => Http::response(['choices' => [['message' => ['content' => null, 'reasoning_content' => '…'], 'finish_reason' => 'length']]])]);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('limite de jetons atteinte pendant le raisonnement');

        (new NvidiaClient)->complete(new LLMRequest(messages: [['role' => 'user', 'content' => 'test']], maxTokens: 200));
    }

    public function test_nvidia_provider_binds_the_nvidia_client_outside_testing(): void
    {
        $this->app['env'] = 'production';
        config(['enrichment.llm.provider' => 'nvidia']);
        $this->app->forgetInstance(LLMClient::class);

        $this->assertInstanceOf(NvidiaClient::class, $this->app->make(LLMClient::class));
    }

    /** @return array<string, mixed> */
    private function completion(string $content): array
    {
        return ['choices' => [['message' => ['content' => $content], 'finish_reason' => 'stop']], 'usage' => ['completion_tokens' => 5]];
    }
}
