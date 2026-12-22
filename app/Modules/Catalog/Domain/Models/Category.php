<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Domain\Models;

use App\Modules\Catalog\Domain\Casts\SanitizedHtml;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Category extends Model
{
    use HasFactory, SoftDeletes;

    protected $table = 'categories';

    protected $fillable = [
        'legacy_drupal_id',
        'parent_id',
        'name',
        'slug',
        'description',
        'meta_title',
        'meta_description',
        'sort_order',
    ];

    protected function casts(): array
    {
        return [
            // SEC-03 : la description est rendue en HTML sur /product/{slug}.
            'description' => SanitizedHtml::class,
        ];
    }

    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    public function children(): HasMany
    {
        return $this->hasMany(self::class, 'parent_id')->orderBy('sort_order')->orderBy('name');
    }

    /**
     * Produits publiés du rayon et de ses sous-rayons (une famille montre tout ce qu'elle regroupe).
     * Un produit présent dans plusieurs d'entre eux n'apparaît qu'une fois.
     *
     * @return Builder<Product>
     */
    public function publishedProducts(): Builder
    {
        $ids = $this->children->modelKeys();
        $ids[] = $this->id;

        return Product::query()
            ->where('status', 'published')
            ->whereHas('categories', fn (Builder $q) => $q->whereIn('categories.id', $ids));
    }

    public function products(): BelongsToMany
    {
        return $this->belongsToMany(Product::class, 'product_categories');
    }

    public function getUrlAttribute(): string
    {
        return route('category.show', ['slug' => $this->slug]);
    }
}
