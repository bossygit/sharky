<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Application;

use App\Modules\Catalog\Domain\Models\Media;
use Illuminate\Console\Command;

/**
 * Copies allégées des images du catalogue. Relançable sans risque : les images déjà traitées
 * sont ignorées, et les originaux ne sont jamais modifiés. Exécutée à chaque déploiement.
 */
class GenerateImageVariantsCommand extends Command
{
    protected $signature = 'catalog:generate-image-variants
        {--limit=0 : Nombre maximal d\'images à traiter (0 = toutes)}
        {--max-seconds=0 : Arrêt propre après cette durée ; la suite se fait au lancement suivant (0 = sans limite)}
        {--force : Recrée aussi les copies existantes}';

    protected $description = 'Génère les copies allégées (WebP et tailles réduites) des images du catalogue';

    public function handle(ImageVariantService $variants): int
    {
        if (! function_exists('imagewebp')) {
            $this->warn('PHP (GD) ne gère pas WebP sur ce serveur : les images d\'origine restent servies.');

            return self::SUCCESS;
        }

        // Une image de 25 Mpx (limite SEC-06) occupe environ 100 Mo une fois décodée.
        ini_set('memory_limit', '512M');

        $limit = (int) $this->option('limit');
        $maxSeconds = (int) $this->option('max-seconds');
        $force = (bool) $this->option('force');
        $start = microtime(true);
        $done = $skipped = $failed = 0;
        $complete = true;

        $media = Media::query()->where('disk', 'public')->where('is_available', true)->orderBy('id')->lazyById(200);
        foreach ($media as $image) {
            if (! $force && $variants->hasWebp($image)) {
                $skipped++;

                continue;
            }
            if (($limit > 0 && $done + $failed >= $limit)
                || ($maxSeconds > 0 && microtime(true) - $start >= $maxSeconds)) {
                $complete = false;
                break;
            }

            try {
                $variants->generate($image);
                $ok = $variants->generateWebp($image);
            } catch (\Throwable $e) {
                report($e);
                $ok = false;
            }
            $ok ? $done++ : $failed++;
        }

        $this->info("Images allégées : {$done}. Déjà prêtes : {$skipped}. Ignorées (absentes ou illisibles) : {$failed}.");
        if (! $complete) {
            $this->warn('Il reste des images à traiter : relancez la commande pour continuer.');
        }

        return self::SUCCESS;
    }
}
