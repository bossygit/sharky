<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Application;

use GdImage;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * Traitement sûr des images uploadées (SEC-06).
 *
 * 1. Type réel vérifié par le contenu (finfo), pas par l'extension ni l'en-tête client.
 * 2. Taille et dimensions bornées AVANT décodage (getimagesize lit l'en-tête seulement)
 *    pour éviter les « pixel bombs » qui épuisent la mémoire de GD.
 * 3. Ré-encodage via GD : supprime toute charge cachée (fichiers polyglottes) et les
 *    métadonnées EXIF (localisation GPS, appareil) ; l'orientation EXIF est appliquée avant.
 * 4. Nom de fichier généré côté serveur (UUID) avec une extension choisie par le serveur.
 */
final class ImageUploadProcessor
{
    public const MAX_BYTES = 5 * 1024 * 1024;

    public const MAX_DIMENSION = 6000;

    public const MAX_PIXELS = 25_000_000;

    /** Type réel accepté → format de sortie. */
    private const ACCEPTED = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/webp' => 'webp',
        'image/gif' => 'png', // GIF ré-encodé en PNG (première image ; animation non conservée)
    ];

    /**
     * @return array{path:string,mime_type:string,bytes:int,width:int,height:int}
     */
    public function store(UploadedFile $file, string $directory = 'products/backoffice', string $disk = 'public'): array
    {
        $mime = (string) $file->getMimeType();
        if (! isset(self::ACCEPTED[$mime])) {
            throw new InvalidArgumentException('Format d\'image non supporté (JPEG, PNG, WebP ou GIF).');
        }
        if ((int) $file->getSize() > self::MAX_BYTES) {
            throw new InvalidArgumentException('Image trop volumineuse (5 Mo maximum).');
        }

        $raw = (string) file_get_contents((string) $file->getRealPath());
        self::assertSafeDimensions($raw);

        $image = @imagecreatefromstring($raw);
        if (! $image instanceof GdImage) {
            throw new InvalidArgumentException('Image illisible ou corrompue.');
        }

        if ($mime === 'image/jpeg') {
            $image = $this->applyExifOrientation($image, (string) $file->getRealPath());
        }

        $format = self::ACCEPTED[$mime];
        if ($format === 'webp' && ! function_exists('imagewebp')) {
            $format = 'jpg';
        }

        $bytes = $this->encode($image, $format);
        $width = imagesx($image);
        $height = imagesy($image);
        imagedestroy($image);

        $path = trim($directory, '/').'/'.Str::uuid().'.'.$format;
        Storage::disk($disk)->put($path, $bytes);

        return [
            'path' => $path,
            'mime_type' => match ($format) {
                'png' => 'image/png',
                'webp' => 'image/webp',
                default => 'image/jpeg',
            },
            'bytes' => strlen($bytes),
            'width' => $width,
            'height' => $height,
        ];
    }

    /**
     * Refuse une image dont les dimensions déclarées sont hors limites, sans la décoder.
     */
    public static function assertSafeDimensions(string $raw): void
    {
        $info = @getimagesizefromstring($raw);
        if ($info === false) {
            throw new InvalidArgumentException('Image illisible ou corrompue.');
        }

        [$width, $height] = $info;
        if ($width < 1 || $height < 1
            || $width > self::MAX_DIMENSION || $height > self::MAX_DIMENSION
            || $width * $height > self::MAX_PIXELS) {
            throw new InvalidArgumentException(sprintf(
                'Dimensions d\'image refusées (%d×%d). Maximum : %d px de côté.',
                $width,
                $height,
                self::MAX_DIMENSION,
            ));
        }
    }

    private function encode(GdImage $image, string $format): string
    {
        if (! imageistruecolor($image)) {
            imagepalettetotruecolor($image);
        }

        ob_start();
        match ($format) {
            'png' => (function () use ($image) {
                imagealphablending($image, false);
                imagesavealpha($image, true);
                imagepng($image, null, 6);
            })(),
            'webp' => imagewebp($image, null, 85),
            default => imagejpeg($image, null, 85),
        };

        return (string) ob_get_clean();
    }

    private function applyExifOrientation(GdImage $image, string $path): GdImage
    {
        if (! function_exists('exif_read_data')) {
            return $image;
        }

        $exif = @exif_read_data($path);
        $rotated = match ((int) ($exif['Orientation'] ?? 1)) {
            3 => imagerotate($image, 180, 0),
            6 => imagerotate($image, -90, 0),
            8 => imagerotate($image, 90, 0),
            default => null,
        };

        if ($rotated instanceof GdImage) {
            imagedestroy($image);

            return $rotated;
        }

        return $image;
    }
}
