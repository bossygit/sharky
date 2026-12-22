<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Modules\Catalog\Application\ImageVariantService;
use App\Modules\Catalog\Application\OrphanMediaCleaner;
use App\Modules\Catalog\Domain\Models\Media;
use App\Modules\Catalog\Domain\Models\Product;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** Copies WebP des images du catalogue. */
class LightImagesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        if (! function_exists('imagewebp')) {
            $this->markTestSkipped('GD sans WebP.');
        }
        Storage::fake('public');
    }

    public function test_command_creates_copies_without_upscaling_and_keeps_the_original(): void
    {
        $media = $this->media('products/legacy/creme.jpg', 700, 500);
        $original = Storage::disk('public')->get($media->path);

        $this->artisan('catalog:generate-image-variants')->assertSuccessful();

        $this->assertSame(
            '/storage/products/legacy/creme.jpg.320.webp 320w, /storage/products/legacy/creme.jpg.480.webp 480w, /storage/products/legacy/creme.jpg.800.webp 700w',
            $media->webpSrcset(),
        );
        Storage::disk('public')->assertMissing('products/legacy/creme.jpg.1200.webp');
        $this->assertSame($original, Storage::disk('public')->get($media->path));
    }

    public function test_command_skips_images_already_done_and_unreadable_files(): void
    {
        $done = $this->media('products/legacy/a.jpg', 400, 400);
        app(ImageVariantService::class)->generateWebp($done);
        Storage::disk('public')->put('products/legacy/b.jpg', 'pas une image');
        Media::create(['disk' => 'public', 'path' => 'products/legacy/b.jpg', 'is_available' => true]);

        $this->artisan('catalog:generate-image-variants')
            ->expectsOutputToContain('Images allégées : 0. Déjà prêtes : 1. Ignorées (absentes ou illisibles) : 1.')
            ->assertSuccessful();
    }

    public function test_image_beyond_the_decoding_limit_uses_its_existing_800_copy(): void
    {
        $media = $this->media('products/legacy/geante_800.jpg', 800, 800);
        Storage::disk('public')->put('products/legacy/geante.png', "\x89PNG\r\n\x1a\n".pack('N', 13).'IHDR'.pack('NN', 6378, 6378)."\x08\x02\x00\x00\x00".pack('N', 0));
        Storage::disk('public')->copy($media->path, 'products/legacy/geante_800.png');
        $huge = Media::create(['disk' => 'public', 'path' => 'products/legacy/geante.png', 'width' => 6378, 'height' => 6378, 'is_available' => true]);

        $this->assertTrue(app(ImageVariantService::class)->generateWebp($huge));
        $this->assertStringEndsWith('geante.png.800.webp 800w', (string) $huge->webpSrcset());
    }

    public function test_product_pages_serve_webp_with_the_original_as_fallback(): void
    {
        $media = $this->media('products/legacy/lait.jpg', 900, 900);
        $product = Product::create([
            'origin' => 'backoffice', 'canonical_path' => '/produits/lait', 'slug' => 'lait',
            'title' => 'Lait corps', 'status' => 'published', 'published_at' => now(),
        ]);
        $product->images()->attach($media->id, ['position' => 0, 'role' => 'primary']);

        $this->get('/')->assertOk()->assertDontSee('type="image/webp"', false);

        app(ImageVariantService::class)->generateWebp($media);

        foreach (['/', '/produits/lait'] as $url) {
            $this->get($url)->assertOk()
                ->assertSee('<source type="image/webp" srcset="/storage/products/legacy/lait.jpg.320.webp 320w', false)
                ->assertSee('<img src="/storage/products/legacy/lait.jpg"', false);
        }
    }

    public function test_deleting_an_orphan_also_deletes_its_copies(): void
    {
        $media = $this->media('products/backoffice/x.jpg', 900, 900);
        app(ImageVariantService::class)->generateWebp($media);

        $this->assertTrue(app(OrphanMediaCleaner::class)->deleteIfOrphan($media));
        $this->assertSame([], Storage::disk('public')->allFiles());
    }

    private function media(string $path, int $width, int $height): Media
    {
        $image = imagecreatetruecolor($width, $height);
        ob_start();
        imagejpeg($image);
        Storage::disk('public')->put($path, (string) ob_get_clean());

        return Media::create(['disk' => 'public', 'path' => $path, 'mime_type' => 'image/jpeg', 'width' => $width, 'height' => $height, 'is_available' => true]);
    }
}
