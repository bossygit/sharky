<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Catalog\Domain\Models\Product;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminDesignTest extends TestCase
{
    use RefreshDatabase;

    private function actingAsAdmin(): void
    {
        $user = User::factory()->create();
        $user->forceFill(['role' => 'admin'])->save();
        $this->actingAs($user);
    }

    private function product(string $title, string $status = 'published', string $description = '<p>Soin.</p>'): void
    {
        Product::create([
            'title' => $title,
            'slug' => str($title)->slug()->toString(),
            'canonical_path' => '/1/1/'.str($title)->slug(),
            'status' => $status,
            'origin' => 'backoffice',
            'description_html' => $description,
        ]);
    }

    public function test_product_list_uses_the_admin_pagination_and_french_statuses(): void
    {
        $this->actingAsAdmin();
        foreach (range(1, 21) as $i) {
            $this->product("Produit {$i}");
        }

        $this->get(route('admin.products.index'))
            ->assertOk()
            ->assertSee('1 à 20 sur 21')
            ->assertSee('Suivant')
            ->assertSee('Publié')
            ->assertDontSee('pagination.next')
            ->assertDontSee('<svg', false);
    }

    public function test_dashboard_to_do_links_open_the_matching_products(): void
    {
        $this->actingAsAdmin();
        $this->product('Fiche complète');
        $this->product('Fiche vide', 'published', '');
        $this->product('Fiche en attente', 'draft', '');

        $url = route('admin.products.index', ['missing' => 'description']);
        $this->get(route('admin.dashboard'))
            ->assertOk()
            ->assertSee('Produits publiés sans description')
            ->assertSee($url, false)
            ->assertDontSee('Commandes à confirmer');

        $this->get($url)
            ->assertOk()
            ->assertSee('Fiche vide')
            ->assertDontSee('Fiche complète')
            ->assertDontSee('Fiche en attente');
    }
}
