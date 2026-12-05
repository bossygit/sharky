<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Application;

use App\Modules\Catalog\Domain\Models\Media;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\LazyCollection;

/**
 * Gestion des médias orphelins (SEC-06).
 *
 * Par prudence, seuls les fichiers uploadés depuis le back-office (préfixe
 * products/backoffice/) sont supprimables automatiquement ; les médias issus de
 * migrations (Drupal, seeders) ne sont jamais supprimés par ce service.
 */
final class OrphanMediaCleaner
{
    public const MANAGED_PREFIX = 'products/backoffice/';

    public function __construct(private ImageVariantService $variants) {}

    public function isManaged(Media $media): bool
    {
        return $media->disk === 'public' && str_starts_with((string) $media->path, self::MANAGED_PREFIX);
    }

    public function isOrphan(Media $media): bool
    {
        return ! DB::table('product_media')->where('media_id', $media->id)->exists()
            && ! DB::table('variant_media')->where('media_id', $media->id)->exists()
            && ! DB::table('brands')->where('logo_media_id', $media->id)->exists();
    }

    public function deleteIfOrphan(Media $media): bool
    {
        if (! $this->isManaged($media) || ! $this->isOrphan($media)) {
            return false;
        }

        $paths = [(string) $media->path];
        foreach (ImageVariantService::WIDTHS as $width) {
            $paths[] = $this->variants->variantRelativePath((string) $media->path, $width);
        }
        Storage::disk($media->disk)->delete($paths);
        $media->delete();

        return true;
    }

    /** @return LazyCollection<int, Media> */
    public function orphans(): LazyCollection
    {
        return Media::query()
            ->whereNotExists(fn ($q) => $q->select(DB::raw(1))->from('product_media')->whereColumn('product_media.media_id', 'media.id'))
            ->whereNotExists(fn ($q) => $q->select(DB::raw(1))->from('variant_media')->whereColumn('variant_media.media_id', 'media.id'))
            ->whereNotExists(fn ($q) => $q->select(DB::raw(1))->from('brands')->whereColumn('brands.logo_media_id', 'media.id'))
            ->orderBy('id')
            ->lazyById(200);
    }
}
