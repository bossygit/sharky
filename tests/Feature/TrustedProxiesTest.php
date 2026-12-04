<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/**
 * SEC-04 : X-Forwarded-For ne doit pas permettre de contourner le rate-limit du login.
 */
class TrustedProxiesTest extends TestCase
{
    use RefreshDatabase;

    public function test_forwarded_for_is_ignored_without_trusted_proxies(): void
    {
        config(['app.trusted_proxies' => '']);
        User::factory()->create(['email' => 'a@b.test', 'role' => 'admin']);

        $statuses = [];
        for ($i = 0; $i < 7; $i++) {
            $statuses[] = $this->withServerVariables(['REMOTE_ADDR' => '198.51.100.7'])
                ->withHeader('X-Forwarded-For', '203.0.113.'.$i)
                ->post(route('admin.login.submit'), ['email' => 'a@b.test', 'password' => 'wrong'])
                ->getStatusCode();
        }

        $this->assertContains(429, $statuses, 'le changement de X-Forwarded-For ne doit pas réinitialiser la limite');
    }

    public function test_login_is_limited_per_email_even_across_ips(): void
    {
        config(['app.trusted_proxies' => '']);
        User::factory()->create(['email' => 'a@b.test', 'role' => 'admin']);

        $statuses = [];
        for ($i = 0; $i < 52; $i++) {
            $statuses[] = $this->withServerVariables(['REMOTE_ADDR' => '198.51.100.'.($i % 250)])
                ->post(route('admin.login.submit'), ['email' => 'a@b.test', 'password' => 'wrong'])
                ->getStatusCode();
        }

        $this->assertContains(429, $statuses, 'une rotation d’IP ne doit pas permettre une force brute illimitée sur un compte');
    }

    public function test_client_ip_comes_from_trusted_proxy_header_when_configured(): void
    {
        config(['app.trusted_proxies' => '10.0.0.1']);

        Route::get('/_test/ip', fn (Request $r) => $r->ip());

        $this->withServerVariables(['REMOTE_ADDR' => '10.0.0.1'])
            ->withHeader('X-Forwarded-For', '203.0.113.9')
            ->get('/_test/ip')
            ->assertSee('203.0.113.9');

        $this->withServerVariables(['REMOTE_ADDR' => '198.51.100.7'])
            ->withHeader('X-Forwarded-For', '203.0.113.9')
            ->get('/_test/ip')
            ->assertSee('198.51.100.7');
    }
}
