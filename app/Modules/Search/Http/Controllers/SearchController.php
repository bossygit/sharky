<?php

declare(strict_types=1);

namespace App\Modules\Search\Http\Controllers;

use App\Modules\Behavior\Application\VisitorSessionService;
use App\Modules\Search\Application\SearchService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Routing\Controller;

class SearchController extends Controller
{
    public function __construct(
        private SearchService $search,
        private VisitorSessionService $sessions,
    ) {}

    public function index(Request $request): View
    {
        // SRCH-02 : requête bornée (la colonne search_logs.query fait 255 caractères ;
        // au-delà, MySQL strict et PostgreSQL rejetaient l'insertion → erreur 500).
        $q = mb_substr(trim((string) $request->query('q', '')), 0, SearchService::MAX_QUERY_LENGTH);
        $started = microtime(true);
        $products = $q !== '' ? $this->search->search($q, 48) : collect();
        $durationMs = (int) round((microtime(true) - $started) * 1000);
        $relaxed = $q !== '' && $this->search->lastSearchWasRelaxed();

        // Les robots ne polluent ni les journaux de recherche ni les signaux de demande.
        if ($q !== '' && ! $this->sessions->isBot()) {
            $this->search->logSearch(
                query: $q,
                // Résultats approchés (aucun produit ne contient tous les mots) : la recherche
                // reste « sans résultat » pour que la demande non satisfaite soit visible.
                hitsCount: $relaxed ? 0 : $products->count(),
                sessionId: $this->sessions->currentId() ?? $this->sessions->resolve()->id,
                durationMs: $durationMs,
            );
        }

        return view('search::index', [
            'query' => $q,
            'products' => $products,
            'count' => $products->count(),
            'relaxed' => $relaxed,
        ]);
    }

    public function suggest(Request $request): View|Response
    {
        $q = mb_substr(trim((string) $request->query('q', '')), 0, SearchService::MAX_QUERY_LENGTH);
        if (mb_strlen($q) < 2) {
            return response('', 200);
        }

        $products = $this->search->search($q, 5);

        return view('search::partials.suggest', [
            'query' => $q,
            'products' => $products,
        ]);
    }
}
