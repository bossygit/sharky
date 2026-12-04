<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Modules\Behavior\Application\BehaviorTracker;
use App\Modules\Behavior\Application\VisitorSessionService;
use App\Modules\Behavior\Domain\Services\TrackedUrl;
use App\Modules\Catalog\Domain\Models\Product;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class TrackingMiddleware
{
    public function __construct(
        private BehaviorTracker $tracker,
        private VisitorSessionService $sessions,
    ) {}

    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        if (! $this->shouldTrack($request) || $this->sessions->isBot()) {
            return $response;
        }

        // Identifiant (et cookie) fixés AVANT l'envoi de la réponse, sans accès base.
        $this->sessions->identify();

        $routeName = $request->route()?->getName();
        $slug = $request->route('slug');
        $drupalId = $request->route('drupalId');
        $method = $request->method();
        // ORD-02 / TRK-01 : pas de paramètres sensibles ni d'UUID de commande dans le tracking.
        $url = TrackedUrl::sanitize($request->fullUrl());

        // TRK-02 : les écritures (session, événement, journal de domaine) et la recherche du
        // produit sont faites après l'envoi de la réponse, hors du temps de chargement de la page.
        app()->terminating(function () use ($routeName, $slug, $drupalId, $method, $url) {
            $productId = $this->resolveProductId($routeName, $slug, $drupalId);

            $this->tracker->track(
                type: $productId ? 'product_viewed' : 'page_view',
                productId: $productId,
                payload: ['route' => $routeName, 'method' => $method],
                url: $url,
            );
        });

        return $response;
    }

    private function shouldTrack(Request $request): bool
    {
        if (! $request->isMethod('GET')) {
            return false;
        }
        if ($request->expectsJson() || $request->ajax()) {
            return false;
        }
        if (str_starts_with($request->path(), 'admin')) {
            return false;
        }
        if (in_array($request->path(), ['up', 'webhooks'], true) || str_starts_with($request->path(), 'webhooks/')) {
            return false;
        }

        return true;
    }

    private function resolveProductId(?string $route, mixed $slug, mixed $drupalId): ?int
    {
        if ($route === 'product.canonical' && is_string($slug)) {
            return Product::query()->where('slug', $slug)->value('id');
        }
        if (in_array($route, ['product.legacy.short', 'product.legacy.full'], true) && is_numeric($drupalId)) {
            return Product::query()->where('legacy_drupal_id', (int) $drupalId)->value('id');
        }

        return null;
    }
}
