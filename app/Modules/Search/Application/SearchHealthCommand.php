<?php

declare(strict_types=1);

namespace App\Modules\Search\Application;

use App\Modules\Catalog\Domain\Models\Product;
use Illuminate\Console\Command;
use Meilisearch\Client;

/**
 * Observabilité de la recherche (SRCH-01) : moteur réellement utilisé, joignabilité et
 * synchronisation de l'index Meilisearch, bascules vers SQL du jour.
 * Code de sortie non nul si Meilisearch est configuré mais indisponible ou désynchronisé
 * (utilisable par un cron de supervision).
 */
class SearchHealthCommand extends Command
{
    protected $signature = 'search:health';

    protected $description = 'État de la recherche : moteur, index Meilisearch, bascules vers SQL';

    public function handle(): int
    {
        $driver = (string) config('scout.driver');
        $published = Product::published()->count();
        $fallbacks = SearchService::fallbackCountToday();

        $this->line("Moteur configuré (SCOUT_DRIVER) : <info>{$driver}</info>");
        $this->line("Produits publiés : {$published}");
        $this->line("Bascules Meilisearch → SQL aujourd'hui : {$fallbacks}");

        if ($driver !== 'meilisearch') {
            $this->warn('Meilisearch n\'est pas utilisé : la recherche passe par SQL (accents, synonymes et références gérés ; pas de tolérance aux fautes de frappe).');

            return self::SUCCESS;
        }

        try {
            $client = new Client((string) config('scout.meilisearch.host'), config('scout.meilisearch.key') ?: null);
            $health = $client->health();
            $documents = (int) ($client->index((new Product)->searchableAs())->stats()['numberOfDocuments'] ?? 0);
        } catch (\Throwable $e) {
            $this->error('Meilisearch injoignable : '.$e->getMessage());

            return self::FAILURE;
        }

        $this->line('Meilisearch : <info>'.($health['status'] ?? 'inconnu').'</info>');
        $this->line("Documents indexés : {$documents}");

        if ($documents !== $published) {
            $this->error("Index désynchronisé : {$documents} document(s) pour {$published} produit(s) publié(s). Lancer : php artisan search:index-products");

            return self::FAILURE;
        }

        return $fallbacks > 0 ? self::FAILURE : self::SUCCESS;
    }
}
