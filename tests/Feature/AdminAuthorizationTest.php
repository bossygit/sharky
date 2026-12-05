<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Admin\Domain\Authorization\Role;
use App\Modules\Commerce\Domain\Models\Order;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * SEC-02 : matrice rôle × route du back-office (AUDIT_TECHNIQUE.md §10.3).
 * Chaque cellule vérifie qu'un rôle accède (pas de 403) ou est refusé (403).
 */
class AdminAuthorizationTest extends TestCase
{
    use RefreshDatabase;

    /** Routes représentatives de chaque capacité : [méthode, nom de route, besoin d'une commande]. */
    private const ROUTES = [
        'dashboard' => ['GET', 'admin.dashboard', false],
        'products' => ['GET', 'admin.products.index', false],
        'product_store' => ['POST', 'admin.products.store', false],
        'brands' => ['GET', 'admin.brands.index', false],
        'categories' => ['GET', 'admin.categories.index', false],
        'enrichment' => ['GET', 'admin.enrichment.index', false],
        'orders' => ['GET', 'admin.orders.index', false],
        'order_show' => ['GET', 'admin.orders.show', true],
        'order_status' => ['POST', 'admin.orders.status', true],
        'commerce_settings' => ['GET', 'admin.commerce.settings', false],
        'commerce_update' => ['PUT', 'admin.commerce.settings.update', false],
        'synonyms' => ['GET', 'admin.search.synonyms', false],
        'synonym_store' => ['POST', 'admin.search.synonyms.store', false],
        'demand' => ['GET', 'admin.demand.index', false],
        'demand_refresh' => ['POST', 'admin.demand.refresh', false],
    ];

    /** Routes autorisées par rôle ; toutes les autres doivent répondre 403. */
    private const ALLOWED = [
        'admin' => ['*'],
        'catalog-editor' => ['dashboard', 'products', 'product_store', 'brands', 'categories', 'enrichment'],
        'order-manager' => ['dashboard', 'orders', 'order_show', 'order_status'],
        'sales-manager' => ['dashboard', 'commerce_settings', 'commerce_update', 'synonyms', 'synonym_store', 'demand', 'demand_refresh'],
        'analyst' => ['dashboard', 'orders', 'demand'],
    ];

    /** @return iterable<string, array{string, string}> */
    public static function matrix(): iterable
    {
        foreach (array_keys(self::ALLOWED) as $role) {
            foreach (array_keys(self::ROUTES) as $route) {
                yield "{$role} → {$route}" => [$role, $route];
            }
        }
    }

    #[DataProvider('matrix')]
    public function test_role_access_matrix(string $role, string $routeKey): void
    {
        $user = User::factory()->create(['role' => $role]);
        [$method, $name, $needsOrder] = self::ROUTES[$routeKey];
        $params = $needsOrder ? [$this->makeOrder()] : [];

        $response = $this->actingAs($user)->call($method, route($name, $params), $this->payloadFor($routeKey));

        $allowed = self::ALLOWED[$role] === ['*'] || in_array($routeKey, self::ALLOWED[$role], true);

        if ($allowed) {
            $this->assertNotSame(403, $response->getStatusCode(), "{$role} devrait accéder à {$routeKey}");
            $this->assertLessThan(500, $response->getStatusCode(), "{$role} → {$routeKey} ne doit pas planter");
        } else {
            $this->assertSame(403, $response->getStatusCode(), "{$role} ne devrait pas accéder à {$routeKey}");
        }
    }

    public function test_customer_cannot_enter_back_office(): void
    {
        $customer = User::factory()->create(['role' => 'customer']);

        $this->actingAs($customer)->get(route('admin.dashboard'))->assertForbidden();
    }

    public function test_customer_cannot_log_into_back_office(): void
    {
        User::factory()->create(['email' => 'client@test.cg', 'role' => 'customer', 'password' => 'secret-pass-123']);

        $this->post(route('admin.login.submit'), ['email' => 'client@test.cg', 'password' => 'secret-pass-123'])
            ->assertSessionHasErrors('email');
        $this->assertGuest();
    }

    public function test_every_back_office_role_can_log_in(): void
    {
        foreach (Role::backOfficeValues() as $i => $role) {
            User::factory()->create(['email' => "staff{$i}@test.cg", 'role' => $role, 'password' => 'secret-pass-123']);

            $this->post(route('admin.login.submit'), ['email' => "staff{$i}@test.cg", 'password' => 'secret-pass-123'])
                ->assertRedirect();
            $this->assertAuthenticated();
            $this->post(route('admin.logout'));
        }
    }

    public function test_analyst_sees_masked_customer_data_in_order_list(): void
    {
        $this->makeOrder();
        $analyst = User::factory()->create(['role' => 'analyst']);

        $this->actingAs($analyst)->get(route('admin.orders.index'))
            ->assertOk()
            ->assertDontSee('jean.client@test.cg')
            ->assertDontSee('Jean Client')
            ->assertSee('j***@test.cg');
    }

    public function test_role_is_not_mass_assignable(): void
    {
        $user = new User(['name' => 'X', 'email' => 'x@test.cg', 'password' => 'p', 'role' => 'admin']);

        $this->assertNull($user->role);
    }

    public function test_create_user_command_assigns_requested_role(): void
    {
        $this->artisan('admin:create-user', [
            '--email' => 'orders@test.cg',
            '--password' => 'UniquePass!42',
            '--role' => 'order-manager',
        ])->assertSuccessful();

        $this->assertSame('order-manager', User::where('email', 'orders@test.cg')->value('role'));

        $this->artisan('admin:create-user', [
            '--email' => 'bad@test.cg',
            '--password' => 'UniquePass!42',
            '--role' => 'customer',
        ])->assertFailed();
    }

    /** @return array<string, mixed> */
    private function payloadFor(string $routeKey): array
    {
        return match ($routeKey) {
            'order_status' => ['status' => 'preparing'],
            'commerce_update' => ['shipping_fee_minor' => 2000],
            'synonym_store' => ['term' => 'champ', 'synonyms' => 'champagne'],
            'product_store' => ['title' => 'Produit test', 'price_minor' => 1000],
            default => [],
        };
    }

    private function makeOrder(): Order
    {
        return Order::create([
            'customer_email' => 'jean.client@test.cg',
            'customer_name' => 'Jean Client',
            'customer_phone' => '+242060000000',
            'delivery_address_text' => 'Brazzaville',
            'payment_method' => 'cash_on_delivery',
            'subtotal_minor' => 1000,
            'shipping_minor' => 0,
            'total_minor' => 1000,
            'placed_at' => now(),
        ]);
    }
}
