<?php

declare(strict_types=1);

namespace App\Modules\Commerce\Application;

use App\Modules\Catalog\Domain\Models\Product;
use App\Modules\Catalog\Domain\Models\Variant;

/**
 * Items au format GA4 (nommage recommandé par Google) pour les événements ecommerce
 * add_to_cart / purchase envoyés depuis la vitrine.
 */
final class Ga4Items
{
    /**
     * Items du panier (structure de CartService::items(), enveloppée par CartController::show()
     * et le panneau latéral : ['item' => [...], 'variant' => ?Variant]).
     *
     * @param  array<int, array{item: array{variant_id:int, title:string, sku:string, price_minor:int, quantity:int}}>  $lines
     * @return array<int, array<string, int|string>>
     */
    public static function fromCartLines(array $lines): array
    {
        return array_map(static fn (array $line) => array_filter([
            'item_id' => $line['item']['sku'] ?: (string) $line['item']['variant_id'],
            'item_name' => $line['item']['title'],
            'price' => $line['item']['price_minor'],
            'quantity' => $line['item']['quantity'],
        ], static fn ($value) => $value !== ''), $lines);
    }

    /**
     * Item unique d'une fiche produit (la quantité est lue côté JavaScript dans le formulaire).
     *
     * @return array<string, int|string>
     */
    public static function fromProductVariant(Product $product, Variant $variant, int $quantity = 1): array
    {
        return array_filter([
            'item_id' => $variant->sku ?: (string) $variant->id,
            'item_name' => $product->title,
            'item_brand' => $product->brand?->name,
            'item_category' => $product->categories->first()?->name,
            'price' => $variant->price_minor,
            'quantity' => $quantity,
        ], static fn ($value) => $value !== null && $value !== '');
    }
}
