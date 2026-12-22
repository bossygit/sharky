<?php

declare(strict_types=1);

namespace App\Modules\Admin\Application;

use App\Modules\Catalog\Application\ImageUploadProcessor;
use App\Modules\Catalog\Application\ImageVariantService;
use App\Modules\Catalog\Application\OrphanMediaCleaner;
use App\Modules\Catalog\Domain\Models\Media;
use App\Modules\Catalog\Domain\Models\Product;
use App\Modules\Catalog\Domain\Models\Variant;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class ProductAdminService
{
    public function __construct(
        private ImageUploadProcessor $images,
        private OrphanMediaCleaner $orphans,
        private ImageVariantService $variants,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(array $data, ?int $userId = null): Product
    {
        return DB::transaction(function () use ($data, $userId) {
            $slug = Product::generateUniqueNewSlug($data['title']);

            $product = Product::create([
                'origin' => 'backoffice',
                'slug' => $slug,
                'canonical_path' => '/produits/'.$slug,
                'langcode' => 'fr',
                'brand_id' => $data['brand_id'] ?? null,
                'title' => $data['title'],
                'short_description_html' => $data['short_description_html'] ?? null,
                'description_html' => $data['description_html'] ?? null,
                'meta_title' => $data['meta_title'] ?? null,
                'meta_description' => $data['meta_description'] ?? null,
                'status' => 'draft',
                'featured' => (bool) ($data['featured'] ?? false),
                'created_by_user_id' => $userId,
                'search_index_dirty' => true,
            ]);

            if (! empty($data['category_ids'])) {
                $product->categories()->sync($data['category_ids']);
            }

            Variant::create([
                'product_id' => $product->id,
                'sku' => $data['sku'] ?? 'SKU-'.Str::upper(Str::random(8)),
                'title' => $data['variant_title'] ?? null,
                'price_minor' => (int) ($data['price_minor'] ?? 0),
                'currency_code' => 'XAF',
                'stock' => isset($data['stock']) ? (int) $data['stock'] : null,
                'on_order' => (bool) ($data['on_order'] ?? false),
                'is_default' => true,
                'status' => 'active',
            ]);

            return $product->fresh(['brand', 'categories', 'variants', 'images']);
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(Product $product, array $data): Product
    {
        return DB::transaction(function () use ($product, $data) {
            $product->update([
                'brand_id' => $data['brand_id'] ?? null,
                'title' => $data['title'],
                'short_description_html' => $data['short_description_html'] ?? null,
                'description_html' => $data['description_html'] ?? null,
                'meta_title' => $data['meta_title'] ?? null,
                'meta_description' => $data['meta_description'] ?? null,
                'featured' => (bool) ($data['featured'] ?? false),
                'search_index_dirty' => true,
            ]);

            if (array_key_exists('category_ids', $data)) {
                $product->categories()->sync($data['category_ids'] ?? []);
            }

            $variant = $product->variants()->where('is_default', true)->first()
                ?? $product->variants()->first();

            if ($variant) {
                $variant->update([
                    'sku' => $data['sku'] ?? $variant->sku,
                    'title' => $data['variant_title'] ?? $variant->title,
                    'price_minor' => (int) ($data['price_minor'] ?? $variant->price_minor),
                    // DATA-02 : champ vidé = stock non suivi (NULL), comme à la création — pas 0 (rupture).
                    'stock' => array_key_exists('stock', $data)
                        ? ($data['stock'] === null ? null : (int) $data['stock'])
                        : $variant->stock,
                    // Absent de la requête (autre appelant que le formulaire) : état inchangé.
                    'on_order' => array_key_exists('on_order', $data)
                        ? (bool) $data['on_order']
                        : $variant->on_order,
                ]);
            }

            return $product->fresh(['brand', 'categories', 'variants', 'images']);
        });
    }

    public function publish(Product $product): Product
    {
        $product->publish();
        $product->search_index_dirty = true;
        $product->save();

        return $product;
    }

    public function archive(Product $product): Product
    {
        $product->status = 'archived';
        $product->search_index_dirty = true;
        $product->save();

        return $product;
    }

    public function attachImage(Product $product, UploadedFile $file, int $position = 0): Media
    {
        // SEC-06 : type réel, taille, dimensions, ré-encodage et nom serveur.
        $stored = $this->images->store($file, 'products/backoffice', 'public');

        $media = Media::create([
            'disk' => 'public',
            'path' => $stored['path'],
            'mime_type' => $stored['mime_type'],
            'bytes' => $stored['bytes'],
            'width' => $stored['width'],
            'height' => $stored['height'],
            'alt_text' => $product->title,
            'is_available' => true,
        ]);

        // Copies allégées : un échec ne bloque pas l'enregistrement (l'original reste servi, et la
        // commande catalog:generate-image-variants complète au déploiement suivant).
        try {
            $this->variants->generate($media);
            $this->variants->generateWebp($media);
        } catch (\Throwable $e) {
            report($e);
        }

        $role = $product->images()->count() === 0 ? 'primary' : 'gallery';
        $product->images()->attach($media->id, [
            'position' => $position,
            'role' => $role,
        ]);

        $product->search_index_dirty = true;
        $product->save();

        return $media;
    }

    public function detachImage(Product $product, Media $media): void
    {
        $product->images()->detach($media->id);
        $product->search_index_dirty = true;
        $product->save();

        // Fichier orphelin : supprimé s'il a été uploadé depuis le back-office et
        // que plus aucun produit ni variante ne le référence.
        $this->orphans->deleteIfOrphan($media);
    }
}
