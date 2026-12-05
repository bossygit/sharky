<?php

declare(strict_types=1);

namespace App\Modules\Behavior\Http\Controllers;

use App\Modules\Behavior\Application\BehaviorTracker;
use App\Modules\Behavior\Domain\Services\TrackedUrl;
use App\Modules\Catalog\Domain\Models\Product;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Routing\Controller;
use Illuminate\Validation\Rule;

/**
 * Point d'entrée public du tracking client (TRK-01).
 * Limité en débit (route), en taille, en types d'événements et en champs.
 */
class BehaviorBeaconController extends Controller
{
    public function __construct(private BehaviorTracker $tracker) {}

    public function store(Request $request): Response
    {
        if (strlen($request->getContent()) > (int) config('behavior.beacon.max_body_bytes', 16_384)) {
            abort(413);
        }

        /** @var array<string, array<string, array{int, int}>> $schemas */
        $schemas = (array) config('behavior.beacon.events', []);

        $data = $request->validate([
            'events' => ['required', 'array', 'max:20'],
            'events.*.type' => ['required', 'string', Rule::in(array_keys($schemas))],
            'events.*.payload' => ['nullable', 'array'],
            'events.*.product_id' => ['nullable', 'integer', 'min:1'],
        ]);

        $productIds = collect($data['events'])->pluck('product_id')->filter()->unique()->values();
        $knownProducts = $productIds->isEmpty()
            ? []
            : array_flip(Product::query()->whereIn('id', $productIds)->pluck('id')->all());

        $url = TrackedUrl::sanitize($request->headers->get('Referer'), $request->getHost());

        foreach ($data['events'] as $event) {
            $productId = $event['product_id'] ?? null;

            $this->tracker->track(
                type: $event['type'],
                productId: $productId !== null && isset($knownProducts[$productId]) ? (int) $productId : null,
                payload: $this->normalizePayload((array) ($event['payload'] ?? []), $schemas[$event['type']]),
                url: $url,
            );
        }

        return response()->noContent();
    }

    /**
     * Ne garde que les champs prévus pour le type, en entiers bornés.
     *
     * @param  array<string, mixed>  $payload
     * @param  array<string, array{int, int}>  $schema
     * @return array<string, int>|null
     */
    private function normalizePayload(array $payload, array $schema): ?array
    {
        $clean = [];
        foreach ($schema as $field => [$min, $max]) {
            if (isset($payload[$field]) && is_numeric($payload[$field])) {
                $clean[$field] = max($min, min($max, (int) $payload[$field]));
            }
        }

        return $clean === [] ? null : $clean;
    }
}
