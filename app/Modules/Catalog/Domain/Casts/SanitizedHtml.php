<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Domain\Casts;

use App\Modules\Catalog\Domain\Services\ProductHtmlSanitizer;
use Illuminate\Contracts\Database\Eloquent\CastsAttributes;
use Illuminate\Database\Eloquent\Model;

/**
 * Cast HTML assaini (SEC-03).
 *
 * - À l'écriture : le HTML stocké est déjà nettoyé (formulaire admin, enrichissement IA, imports).
 * - À la lecture : le HTML déjà en base avant ce correctif est neutralisé au rendu,
 *   sans modifier les données existantes.
 *
 * @implements CastsAttributes<string|null, string|null>
 */
final class SanitizedHtml implements CastsAttributes
{
    public function get(Model $model, string $key, mixed $value, array $attributes): ?string
    {
        return $value === null ? null : app(ProductHtmlSanitizer::class)->sanitize((string) $value);
    }

    public function set(Model $model, string $key, mixed $value, array $attributes): ?string
    {
        return $value === null ? null : app(ProductHtmlSanitizer::class)->sanitize((string) $value);
    }
}
