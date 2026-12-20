<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Catalog\Application\ImageVariantService;
use App\Modules\Catalog\Domain\Models\Media;
use App\Modules\Catalog\Domain\Models\Product;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * SEC-06 : contrôle, ré-encodage et nettoyage des images produit.
 */
class ImageUploadSecurityTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');
        $this->admin = User::factory()->create(['role' => 'admin']);
    }

    public function test_valid_image_is_reencoded_with_server_generated_name(): void
    {
        $this->createProduct([UploadedFile::fake()->image('Photo Client (1).JPG', 800, 600)]);

        $media = Media::firstOrFail();
        $this->assertMatchesRegularExpression('#^products/backoffice/[0-9a-f-]{36}\.jpg$#', $media->path);
        $this->assertSame('image/jpeg', $media->mime_type);
        $this->assertSame(800, $media->width);
        $this->assertSame(600, $media->height);
        Storage::disk('public')->assertExists($media->path);
    }

    public function test_non_image_disguised_as_jpeg_is_rejected(): void
    {
        $fake = UploadedFile::fake()->createWithContent('photo.jpg', "<?php echo 'pwned';");

        $this->createProduct([$fake])->assertSessionHasErrors('images.0');

        $this->assertSame(0, Media::count());
        $this->assertSame([], Storage::disk('public')->allFiles());
    }

    public function test_oversized_dimensions_are_rejected(): void
    {
        $this->createProduct([UploadedFile::fake()->image('immense.png', 6500, 10)])
            ->assertSessionHasErrors('images.0');

        $this->assertSame(0, Media::count());
    }

    public function test_polyglot_payload_appended_to_image_is_stripped(): void
    {
        $jpeg = UploadedFile::fake()->image('base.jpg', 50, 50);
        $payload = file_get_contents($jpeg->getRealPath())."<?php system(\$_GET['c']); ?>";
        $polyglot = UploadedFile::fake()->createWithContent('poly.jpg', $payload);

        $this->createProduct([$polyglot]);

        $stored = Storage::disk('public')->get(Media::firstOrFail()->path);
        $this->assertStringNotContainsString('<?php', (string) $stored);
    }

    public function test_detaching_an_uploaded_image_deletes_the_orphan_file(): void
    {
        $this->createProduct([UploadedFile::fake()->image('a.jpg', 100, 100)]);
        $product = Product::firstOrFail();
        $media = Media::firstOrFail();

        $this->actingAs($this->admin)
            ->delete(route('admin.products.images.destroy', [$product, $media]))
            ->assertRedirect();

        $this->assertNull(Media::find($media->id));
        Storage::disk('public')->assertMissing($media->path);
    }

    public function test_edit_form_with_images_has_no_nested_form(): void
    {
        // Un <form> de suppression d'image imbriqué fermait le formulaire principal :
        // le bouton « Enregistrer » se retrouvait hors formulaire et ne faisait rien.
        $this->createProduct([UploadedFile::fake()->image('a.jpg', 100, 100)]);
        $product = Product::firstOrFail();
        $media = Media::firstOrFail();

        $html = $this->actingAs($this->admin)
            ->get(route('admin.products.edit', $product))
            ->assertOk()
            ->getContent();

        $action = route('admin.products.update', $product);
        $start = strpos($html, 'action="'.$action.'"');
        $this->assertNotFalse($start);
        $end = strpos($html, '</form>', $start);
        $mainForm = substr($html, $start, $end - $start);

        $this->assertStringNotContainsString('<form', $mainForm);
        $this->assertStringContainsString('Enregistrer', $mainForm);
        $this->assertStringContainsString('name="stock"', $mainForm);
        $this->assertStringContainsString('form="remove-image-'.$media->id.'"', $mainForm);
        $this->assertStringContainsString('id="remove-image-'.$media->id.'"', $html);
    }

    public function test_image_shared_with_another_product_is_not_deleted(): void
    {
        $this->createProduct([UploadedFile::fake()->image('a.jpg', 100, 100)]);
        $product = Product::firstOrFail();
        $media = Media::firstOrFail();
        $other = Product::create([
            'origin' => 'backoffice', 'canonical_path' => '/produits/autre', 'slug' => 'autre',
            'title' => 'Autre', 'status' => 'draft',
        ]);
        $other->images()->attach($media->id, ['position' => 0, 'role' => 'primary']);

        $this->actingAs($this->admin)->delete(route('admin.products.images.destroy', [$product, $media]));

        $this->assertNotNull(Media::find($media->id));
        Storage::disk('public')->assertExists($media->path);
    }

    public function test_prune_command_is_read_only_without_force(): void
    {
        Storage::disk('public')->put('products/backoffice/orphan.jpg', 'x');
        $orphan = Media::create(['disk' => 'public', 'path' => 'products/backoffice/orphan.jpg', 'is_available' => true]);
        $legacy = Media::create(['disk' => 'public', 'path' => 'products/drupal/legacy.jpg', 'is_available' => true]);

        $this->artisan('media:prune-orphans')->assertSuccessful();
        $this->assertNotNull(Media::find($orphan->id));

        $this->artisan('media:prune-orphans', ['--force' => true])->assertSuccessful();
        $this->assertNull(Media::find($orphan->id));
        $this->assertNotNull(Media::find($legacy->id), 'les médias hors back-office ne sont jamais supprimés');
    }

    public function test_variant_generation_skips_pixel_bombs(): void
    {
        // En-tête PNG déclarant 20000×20000 px (400 Mpx) : ne doit pas être décodé.
        $header = "\x89PNG\r\n\x1a\n".pack('N', 13).'IHDR'.pack('NN', 20000, 20000)."\x08\x02\x00\x00\x00".pack('N', 0);
        Storage::disk('public')->put('products/backoffice/bomb.png', $header);
        $media = Media::create(['disk' => 'public', 'path' => 'products/backoffice/bomb.png', 'is_available' => true]);

        app(ImageVariantService::class)->generate($media);

        Storage::disk('public')->assertMissing('products/backoffice/bomb_400.png');
    }

    /** @param list<UploadedFile> $images */
    private function createProduct(array $images)
    {
        return $this->actingAs($this->admin)->post(route('admin.products.store'), [
            'title' => 'Vin avec image',
            'price_minor' => 10000,
            'images' => $images,
        ]);
    }
}
