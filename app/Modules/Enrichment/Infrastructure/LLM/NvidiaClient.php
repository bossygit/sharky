<?php

declare(strict_types=1);

namespace App\Modules\Enrichment\Infrastructure\LLM;

use App\Modules\Enrichment\Domain\Contracts\LLMClient;
use App\Modules\Enrichment\Domain\Contracts\LLMRequest;
use App\Modules\Enrichment\Domain\Contracts\LLMResponse;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Http;
use RuntimeException;

class NvidiaClient implements LLMClient
{
    private const DEFAULT_BASE_URL = 'https://integrate.api.nvidia.com/v1';

    private const DEFAULT_MODEL = 'nvidia/nemotron-3.5-super-vl-120b-a12b';

    public function complete(LLMRequest $request): LLMResponse
    {
        $apiKey = config('enrichment.llm.nvidia.api_key');

        if (! $apiKey) {
            throw new RuntimeException('NVIDIA_API_KEY manquante.');
        }

        $payload = [
            'model' => (string) config('enrichment.llm.nvidia.model') ?: self::DEFAULT_MODEL,
            'messages' => $request->messages,
            'temperature' => $request->temperature ?? 0.2,
        ];

        if ($request->topP !== null) {
            $payload['top_p'] = $request->topP;
        }

        if ($request->maxTokens !== null) {
            $payload['max_tokens'] = $request->maxTokens;
        }

        if ($request->jsonMode) {
            $payload['response_format'] = ['type' => 'json_object'];
        }

        // Raisonnement des modèles qui le proposent : envoyé seulement s'il est configuré
        // (true/false, 1/0, on/off), car d'autres modèles du catalogue refusent ce paramètre.
        $setting = config('enrichment.llm.nvidia.enable_thinking');
        $thinking = $setting === null || $setting === ''
            ? null
            : filter_var($setting, FILTER_VALIDATE_BOOL, FILTER_NULL_ON_FAILURE);
        if ($thinking !== null) {
            $payload['chat_template_kwargs'] = ['enable_thinking' => $thinking];
        }

        $baseUrl = rtrim((string) config('enrichment.llm.nvidia.base_url') ?: self::DEFAULT_BASE_URL, '/').'/';

        $response = Http::baseUrl($baseUrl)
            ->withToken($apiKey)
            ->timeout((int) config('enrichment.llm.nvidia.timeout', 60))
            ->retry(
                max(1, (int) config('enrichment.llm.nvidia.max_retries', 5)),
                fn (int $attempt) => (int) min(30000, (100 * (2 ** ($attempt - 1))) + random_int(0, 1000)),
                fn (\Throwable $e) => $this->shouldRetry($e),
            )
            ->post('chat/completions', $payload)
            ->throw();

        $content = $response->json('choices.0.message.content');

        if (! is_string($content) || $content === '') {
            // Cas observé avec un modèle à raisonnement : la limite de jetons atteinte pendant la
            // réflexion, sans réponse.
            throw new RuntimeException($response->json('choices.0.finish_reason') === 'length'
                ? 'Réponse NVIDIA vide : limite de jetons atteinte pendant le raisonnement (NVIDIA_ENABLE_THINKING=false ou plus de jetons).'
                : 'Réponse NVIDIA vide.');
        }

        return new LLMResponse(
            content: $content,
            usage: $response->json('usage'),
        );
    }

    private function shouldRetry(\Throwable $e): bool
    {
        if ($e instanceof RequestException) {
            $status = $e->response?->status();

            return $status === 429 || ($status !== null && $status >= 500);
        }

        return false;
    }
}
