<?php

declare(strict_types=1);

namespace App\Modules\Commerce\Domain\Models;

use Illuminate\Database\Eloquent\Model;

class CommerceSetting extends Model
{
    protected $fillable = ['key', 'value'];

    protected function casts(): array
    {
        return ['value' => 'array'];
    }

    /**
     * Valeur d'un paramètre. Mémorisée pour la durée de la requête (PERF-01) : le contact et
     * les frais de livraison étaient relus en base plusieurs fois par page.
     */
    public static function getValue(string $key, mixed $default = null): mixed
    {
        $memo = app(CommerceSettingMemo::class);
        if (! array_key_exists($key, $memo->values)) {
            $memo->values[$key] = self::query()->where('key', $key)->first()?->value;
        }

        return $memo->values[$key] ?? $default;
    }

    public static function setValue(string $key, mixed $value): void
    {
        self::query()->updateOrCreate(['key' => $key], ['value' => $value]);
        app(CommerceSettingMemo::class)->values[$key] = $value;
    }

    public static function shippingFeeMinor(): int
    {
        $stored = self::getValue('shipping_fee_minor');

        return is_numeric($stored)
            ? (int) $stored
            : (int) config('commerce.delivery.fee_minor', 1000);
    }

    /** Montant des produits à partir duquel la livraison est offerte (0 : jamais offerte). */
    public static function freeShippingThresholdMinor(): int
    {
        $stored = self::getValue('free_shipping_threshold_minor');

        return is_numeric($stored)
            ? (int) $stored
            : (int) config('commerce.delivery.free_threshold_minor', 20000);
    }

    /** Frais de livraison d'une commande : offerts dès que les produits atteignent le seuil. */
    public static function shippingFeeForSubtotal(int $subtotalMinor): int
    {
        $threshold = self::freeShippingThresholdMinor();

        return $threshold > 0 && $subtotalMinor >= $threshold ? 0 : self::shippingFeeMinor();
    }

    /** Délai des produits sur commande, à lire après « livraison sous » (ex. « 2 à 5 jours »). */
    public static function onOrderDelay(): string
    {
        $stored = self::getValue('on_order_delay');

        return is_string($stored) && trim($stored) !== ''
            ? trim($stored)
            : (string) config('commerce.on_order.delay', '2 à 5 jours');
    }
}
