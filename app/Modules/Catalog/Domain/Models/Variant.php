<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Domain\Models;

use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;
use NumberFormatter;

/**
 * @property int $id
 * @property int $product_id
 * @property int|null $legacy_drupal_id
 * @property string $sku
 * @property string|null $title
 * @property int $price_minor
 * @property string $currency_code
 * @property int|null $list_price_minor
 * @property int|null $stock
 * @property bool $on_order
 * @property int|null $weight_grams
 * @property array<string, mixed>|null $options
 * @property bool $is_default
 * @property string $status
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property Carbon|null $deleted_at
 * @property-read Product|null $product
 * @property-read Collection<int, Media> $images
 */
class Variant extends Model
{
    use HasFactory, SoftDeletes;

    protected $table = 'variants';

    protected $fillable = [
        'product_id',
        'legacy_drupal_id',
        'sku',
        'title',
        'price_minor',
        'currency_code',
        'list_price_minor',
        'stock',
        'on_order',
        'weight_grams',
        'options',
        'is_default',
        'status',
    ];

    protected function casts(): array
    {
        return [
            'price_minor' => 'integer',
            'list_price_minor' => 'integer',
            'stock' => 'integer',
            'on_order' => 'boolean',
            'weight_grams' => 'integer',
            'options' => 'array',
            'is_default' => 'boolean',
        ];
    }

    /** @return BelongsTo<Product, $this> */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    /** @return BelongsToMany<Media, $this> */
    public function images(): BelongsToMany
    {
        return $this->belongsToMany(Media::class, 'variant_media')
            ->withPivot('position')
            ->orderByPivot('position');
    }

    /**
     * « Sur commande » : se commande sans limite de stock, la boutique le fait venir après la
     * commande (délai : CommerceSetting::onOrderDelay()). Le stock n'est alors ni vérifié ni décompté.
     */
    public function isOnOrder(): bool
    {
        return $this->status === 'active' && $this->on_order;
    }

    /** En stock à la boutique (stock positif ou non suivi), hors produits sur commande. */
    public function isInStock(): bool
    {
        return $this->status === 'active' && ! $this->on_order && ($this->stock === null || $this->stock > 0);
    }

    /** Peut être ajouté au panier ou commandé : en stock ou sur commande. */
    public function isOrderable(): bool
    {
        return $this->isOnOrder() || $this->isInStock();
    }

    /** Le stock est vérifié à la commande et décompté à la confirmation. */
    public function tracksStock(): bool
    {
        return ! $this->on_order && $this->stock !== null;
    }

    public function hasStockFor(int $quantity): bool
    {
        return ! $this->tracksStock() || $this->stock >= $quantity;
    }

    public function availability(): string
    {
        if ($this->status !== 'active') {
            return 'OutOfStock';
        }
        if ($this->on_order) {
            return 'BackOrder';
        }
        if ($this->stock === null) {
            return 'InStock';
        }
        if ($this->stock <= 0) {
            return 'OutOfStock';
        }
        if ($this->stock < 5) {
            return 'LimitedAvailability';
        }

        return 'InStock';
    }

    /**
     * Formate le prix en FCFA (XAF — pas de décimale).
     */
    public function getFormattedPriceAttribute(): string
    {
        return self::formatXaf($this->price_minor);
    }

    public static function formatXaf(int $minor): string
    {
        $formatter = new NumberFormatter('fr_FR', NumberFormatter::DECIMAL);
        $formatter->setAttribute(NumberFormatter::MIN_FRACTION_DIGITS, 0);
        $formatter->setAttribute(NumberFormatter::MAX_FRACTION_DIGITS, 0);

        return $formatter->format($minor).' FCFA';
    }
}
