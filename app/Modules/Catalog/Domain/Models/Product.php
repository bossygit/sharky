<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Domain\Models;

use App\Modules\Catalog\Domain\Casts\SanitizedHtml;
use App\Modules\Enrichment\Domain\Models\EnrichmentDraft;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Laravel\Scout\Searchable;

/**
 * @property int $id
 * @property string $uuid
 * @property int|null $legacy_drupal_id
 * @property string $origin
 * @property string $canonical_path
 * @property string $slug
 * @property string $langcode
 * @property int|null $brand_id
 * @property string $title
 * @property string|null $short_description_html
 * @property string|null $description_html
 * @property array<int|string, mixed>|null $features
 * @property array<string, mixed>|null $specifications
 * @property array<int|string, mixed>|null $faqs
 * @property string|null $meta_title
 * @property string|null $meta_description
 * @property string $status
 * @property Carbon|null $published_at
 * @property int|null $created_by_user_id
 * @property bool $featured
 * @property bool $search_index_dirty
 * @property string $ai_enrichment_status
 * @property string|null $ai_confidence
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property Carbon|null $deleted_at
 * @property-read Brand|null $brand
 * @property-read Collection<int, Category> $categories
 * @property-read Collection<int, Variant> $variants
 * @property-read Collection<int, Media> $images
 */
class Product extends Model
{
    use HasFactory, Searchable, SoftDeletes;

    /** Libellés affichés dans le back-office. */
    public const STATUS_LABELS = ['draft' => 'Brouillon', 'published' => 'Publié', 'archived' => 'Archivé'];

    protected $table = 'products';

    protected $fillable = [
        'uuid',
        'legacy_drupal_id',
        'origin',
        'canonical_path',
        'slug',
        'langcode',
        'brand_id',
        'title',
        'short_description_html',
        'description_html',
        'features',
        'specifications',
        'faqs',
        'meta_title',
        'meta_description',
        'status',
        'published_at',
        'created_by_user_id',
        'featured',
        'search_index_dirty',
        'ai_enrichment_status',
        'ai_confidence',
    ];

    protected function casts(): array
    {
        return [
            'short_description_html' => SanitizedHtml::class,
            'description_html' => SanitizedHtml::class,
            'features' => 'array',
            'specifications' => 'array',
            'faqs' => 'array',
            'featured' => 'boolean',
            'search_index_dirty' => 'boolean',
            'published_at' => 'datetime',
            'ai_confidence' => 'decimal:2',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (Product $product) {
            if (empty($product->uuid)) {
                $product->uuid = (string) Str::uuid();
            }
        });
    }

    // ─── Relations ───────────────────────────────────────────────────────────

    /** @return BelongsTo<Brand, $this> */
    public function brand(): BelongsTo
    {
        return $this->belongsTo(Brand::class);
    }

    /** @return BelongsToMany<Category, $this> */
    public function categories(): BelongsToMany
    {
        return $this->belongsToMany(Category::class, 'product_categories');
    }

    /** @return HasMany<Variant, $this> */
    public function variants(): HasMany
    {
        return $this->hasMany(Variant::class);
    }

    /** @return HasMany<EnrichmentDraft, $this> */
    public function enrichmentDrafts(): HasMany
    {
        return $this->hasMany(EnrichmentDraft::class);
    }

    public function defaultVariant(): HasMany
    {
        return $this->variants()->where('is_default', true);
    }

    /** @return BelongsToMany<Media, $this> */
    public function images(): BelongsToMany
    {
        return $this->belongsToMany(Media::class, 'product_media')
            ->withPivot(['position', 'role'])
            ->orderByPivot('position');
    }

    // ─── Scopes ─────────────────────────────────────────────────────────────

    public function scopePublished(Builder $q): Builder
    {
        return $q->where('status', 'published')->whereNotNull('published_at');
    }

    public function scopeLegacy(Builder $q): Builder
    {
        return $q->where('origin', 'drupal_migration');
    }

    public function scopeFeatured(Builder $q): Builder
    {
        return $q->where('featured', true);
    }

    // ─── Helpers métier ─────────────────────────────────────────────────────

    public function isLegacy(): bool
    {
        return $this->origin === 'drupal_migration';
    }

    public function url(): string
    {
        return url($this->canonical_path);
    }

    public function primaryImage(): ?Media
    {
        // Image 'primary' explicite, sinon première de la galerie, sinon image
        // de la variation par défaut.
        $img = $this->images
            ->sortBy(fn (Media $m) => $m->pivot->role === 'primary' ? 0 : 1)
            ->first(fn (Media $m) => $m->is_available);

        if ($img) {
            return $img;
        }

        $default = $this->variants->firstWhere('is_default', true) ?? $this->variants->first();

        return $default?->images->firstWhere('is_available', true);
    }

    public function priceMinor(): ?int
    {
        $v = $this->variants->firstWhere('is_default', true) ?? $this->variants->first();

        return $v?->price_minor;
    }

    public function formattedPrice(): ?string
    {
        $price = $this->priceMinor();

        return $price !== null ? Variant::formatXaf($price) : null;
    }

    /**
     * Points clés à afficher sur la fiche : textes non vides, dans l'ordre. Le champ peut contenir
     * autre chose qu'une liste de textes (JSON invalide saisi dans l'admin, ancien import) : on
     * ignore ce qui ne s'affiche pas proprement plutôt que de casser la page.
     *
     * @return list<string>
     */
    public function displayFeatures(): array
    {
        if (! is_array($this->features)) {
            return [];
        }

        $features = array_map(fn ($feature) => is_string($feature) ? trim($feature) : '', $this->features);

        return array_values(array_filter($features, fn (string $feature) => $feature !== ''));
    }

    /**
     * Questions fréquentes à afficher : paires question/réponse complètes uniquement (format
     * produit par l'enrichissement : [{"q": ..., "a": ...}]).
     *
     * @return list<array{q: string, a: string}>
     */
    public function displayFaqs(): array
    {
        if (! is_array($this->faqs)) {
            return [];
        }

        $faqs = [];
        foreach ($this->faqs as $item) {
            $question = is_array($item) && is_string($item['q'] ?? null) ? trim($item['q']) : '';
            $answer = is_array($item) && is_string($item['a'] ?? null) ? trim($item['a']) : '';
            if ($question !== '' && $answer !== '') {
                $faqs[] = ['q' => $question, 'a' => $answer];
            }
        }

        return $faqs;
    }

    public function publish(): void
    {
        $this->status = 'published';
        $this->published_at ??= now();
        $this->save();
    }

    /**
     * Génère un slug unique pour un nouveau produit. Ignore les produits legacy
     * (qui peuvent avoir des slugs dupliqués distingués par leur drupal_id).
     */
    public static function generateUniqueNewSlug(string $title): string
    {
        $base = Str::slug($title) ?: 'produit';
        $slug = $base;
        $n = 2;
        // DATA-01 : on inclut les produits supprimés (soft delete), dont le canonical_path
        // reste réservé par la contrainte d'unicité.
        while (
            self::withTrashed()
                ->where(function (Builder $q) use ($slug) {
                    $q->where(fn (Builder $q) => $q->where('origin', '<>', 'drupal_migration')->where('slug', $slug))
                        ->orWhere('canonical_path', '/produits/'.$slug);
                })
                ->exists()
        ) {
            $slug = $base.'-'.$n;
            $n++;
        }

        return $slug;
    }

    // ─── Scout / Meilisearch ─────────────────────────────────────────────────

    public function toSearchableArray(): array
    {
        $this->loadMissing(['brand', 'categories', 'variants']);

        return [
            'id' => $this->id,
            'title' => $this->title,
            'slug' => $this->slug,
            'canonical_path' => $this->canonical_path,
            'brand_name' => $this->brand?->name,
            'category_names' => $this->categories->pluck('name')->values()->all(),
            'description_text' => trim(strip_tags((string) ($this->short_description_html ?: $this->description_html ?: ''))),
            'sku' => $this->variants->pluck('sku')->filter()->values()->all(),
            'price_minor' => $this->priceMinor(),
            'status' => $this->status,
        ];
    }

    public function shouldBeSearchable(): bool
    {
        return $this->status === 'published' && $this->published_at !== null;
    }

    public function searchableAs(): string
    {
        return 'products';
    }
}
