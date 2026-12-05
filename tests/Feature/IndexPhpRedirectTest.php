<?php

declare(strict_types=1);

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class IndexPhpRedirectTest extends TestCase
{
    use RefreshDatabase;

    public function test_index_php_redirects_permanently_to_the_home_page(): void
    {
        $this->get('/index.php')->assertStatus(301)->assertRedirect('http://localhost/');
        $this->get('/index.php/')->assertStatus(301)->assertRedirect('http://localhost/');
    }

    public function test_index_php_prefix_is_removed_and_query_string_kept(): void
    {
        $this->get('/index.php/871/155/dermobacter-solution?utm_source=x&b=2')
            ->assertStatus(301)
            ->assertRedirect('http://localhost/871/155/dermobacter-solution?utm_source=x&b=2');
        $this->get('/INDEX.PHP/recherche?q=savon')->assertStatus(301)->assertRedirect('http://localhost/recherche?q=savon');
        $this->get('/index.php?q=1')->assertStatus(301)->assertRedirect('http://localhost/?q=1');
    }

    public function test_post_requests_and_lookalike_paths_are_not_redirected(): void
    {
        $this->post('/index.php/webhooks/payments/mtn')->assertStatus(404);
        $this->get('/index.phpx')->assertStatus(404);
        $this->get('/')->assertOk();
    }
}
