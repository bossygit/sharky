<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Application;

use App\Modules\Catalog\Domain\Models\Media;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;

class ImageVariantService
{
    /** @var list<int> */
    public const WIDTHS = [400, 800];

    /**
     * Largeurs des copies WebP, servies en priorité (2 à 5 fois plus légères que l'original).
     * 320 et 480 : cartes produit sur téléphone ; 800 et 1200 : fiche produit.
     *
     * @var list<int>
     */
    public const WEBP_WIDTHS = [320, 480, 800, 1200];

    private const WEBP_QUALITY = 78;

    public function variantRelativePath(string $path, int $width): string
    {
        $dir = dirname($path);
        $name = pathinfo($path, PATHINFO_FILENAME);
        $ext = pathinfo($path, PATHINFO_EXTENSION);
        $prefix = $dir === '.' ? '' : $dir.'/';

        return $prefix.$name.'_'.$width.'.'.$ext;
    }

    /** Le nom garde l'extension d'origine : « a.jpg » et « a.png » ne partagent pas leurs copies. */
    public function webpRelativePath(string $path, int $width): string
    {
        return $path.'.'.$width.'.webp';
    }

    /** @return list<string> toutes les copies possibles d'une image (à supprimer avec elle) */
    public function allRelativePaths(string $path): array
    {
        return [
            ...array_map(fn (int $width) => $this->variantRelativePath($path, $width), self::WIDTHS),
            ...array_map(fn (int $width) => $this->webpRelativePath($path, $width), self::WEBP_WIDTHS),
        ];
    }

    public function hasWebp(Media $media): bool
    {
        return Storage::disk('public')->exists($this->webpRelativePath((string) $media->path, self::WEBP_WIDTHS[0]));
    }

    /**
     * Copies WebP, de la plus petite largeur à la première qui atteint celle de l'image (jamais
     * d'agrandissement). La plus petite est écrite en dernier : sa présence signale un lot complet.
     *
     * @return bool faux si l'image est absente ou illisible, ou si le serveur ne gère pas WebP
     */
    public function generateWebp(Media $media): bool
    {
        if ($media->disk !== 'public' || (string) $media->path === '' || ! function_exists('imagewebp')) {
            return false;
        }

        $src = $this->webpSource((string) $media->path);
        if ($src === null) {
            return false;
        }

        $origW = imagesx($src);
        $origH = imagesy($src);
        $copies = [];
        foreach (self::WEBP_WIDTHS as $step) {
            $width = min($step, $origW);
            $height = max(1, (int) round($origH * ($width / $origW)));
            $dest = imagecreatetruecolor($width, $height);
            imagealphablending($dest, false);
            imagesavealpha($dest, true);
            imagecopyresampled($dest, $src, 0, 0, 0, 0, $width, $height, $origW, $origH);

            ob_start();
            $encoded = imagewebp($dest, null, self::WEBP_QUALITY);
            $bytes = (string) ob_get_clean();
            imagedestroy($dest);
            if (! $encoded || $bytes === '') {
                imagedestroy($src);

                return false;
            }
            $copies[$this->webpRelativePath((string) $media->path, $step)] = $bytes;

            if ($origW <= $step) {
                break;
            }
        }
        imagedestroy($src);

        foreach (array_reverse($copies, true) as $path => $bytes) {
            if (! Storage::disk('public')->put($path, $bytes)) {
                return false;
            }
        }

        return true;
    }

    /**
     * Image d'origine, ou à défaut sa copie de 800 px : quelques images migrées dépassent la
     * limite de décodage (SEC-06), mais leur copie a été créée avant cette limite.
     */
    private function webpSource(string $path): ?\GdImage
    {
        $disk = Storage::disk('public');
        foreach ([$path, $this->variantRelativePath($path, 800)] as $candidate) {
            if (! $disk->exists($candidate)) {
                continue;
            }
            $raw = (string) $disk->get($candidate);
            try {
                ImageUploadProcessor::assertSafeDimensions($raw);
            } catch (\InvalidArgumentException) {
                continue;
            }
            $image = @imagecreatefromstring($raw);
            if ($image !== false) {
                return $image;
            }
        }

        return null;
    }

    public function generate(Media $media): void
    {
        if ($media->disk !== 'public' || $media->path === '') {
            return;
        }

        $disk = Storage::disk('public');
        if (! $disk->exists($media->path)) {
            return;
        }

        $raw = (string) $disk->get($media->path);
        try {
            // SEC-06 : ne jamais décoder une image aux dimensions démesurées (pixel bomb).
            ImageUploadProcessor::assertSafeDimensions($raw);
        } catch (\InvalidArgumentException $e) {
            Log::warning('Variantes d\'image ignorées : '.$e->getMessage(), ['media_id' => $media->id]);

            return;
        }

        $src = @imagecreatefromstring($raw);
        if ($src === false) {
            return;
        }

        $origW = imagesx($src);
        $origH = imagesy($src);
        $ext = strtolower((string) pathinfo($media->path, PATHINFO_EXTENSION));

        foreach (self::WIDTHS as $width) {
            if ($origW <= $width) {
                continue;
            }

            $height = max(1, (int) round($origH * ($width / $origW)));
            $dest = imagecreatetruecolor($width, $height);
            if ($ext === 'png') {
                imagealphablending($dest, false);
                imagesavealpha($dest, true);
            }
            imagecopyresampled($dest, $src, 0, 0, 0, 0, $width, $height, $origW, $origH);

            ob_start();
            match ($ext) {
                'png' => imagepng($dest, null, 6),
                'webp' => function_exists('imagewebp') ? imagewebp($dest, null, 80) : imagejpeg($dest, null, 82),
                default => imagejpeg($dest, null, 82),
            };
            $out = (string) ob_get_clean();
            imagedestroy($dest);

            $disk->put($this->variantRelativePath($media->path, $width), $out);
        }

        imagedestroy($src);
    }
}
