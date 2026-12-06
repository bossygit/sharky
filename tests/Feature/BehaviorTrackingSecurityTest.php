<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Modules\Behavior\Domain\Models\BehaviorEvent;
use App\Modules\Behavior\Domain\Models\VisitorSession;
use App\Modules\Behavior\Domain\Services\TrackedUrl;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * SEC-07 (cookie visiteur) et TRK-01 (beacon public, URLs collectées).
 */
class BehaviorTrackingSecurityTest extends TestCase
{
    use RefreshDatabase;

    public function test_visitor_cookie_is_http_only_lax_and_not_secure_over_plain_http(): void
    {
        $cookie = $this->get('http://localhost/')->getCookie('nasande_sid', false);

        $this->assertNotNull($cookie);
        $this->assertTrue($cookie->isHttpOnly());
        $this->assertSame('lax', $cookie->getSameSite());
        $this->assertFalse($cookie->isSecure(), 'pas de Secure en HTTP local (sinon le cookie serait perdu)');
        $this->assertTrue(Str::isUuid($cookie->getValue()), 'valeur en clair : un UUID');
    }

    public function test_visitor_cookie_is_secure_over_https(): void
    {
        $cookie = $this->get('https://localhost/')->getCookie('nasande_sid', false);

        $this->assertTrue($cookie->isSecure());
    }

    public function test_visitor_cookie_is_secure_when_forced_by_config(): void
    {
        config(['session.secure' => true]);

        $this->assertTrue($this->get('/')->getCookie('nasande_sid', false)->isSecure());
    }

    public function test_beacon_reuses_the_visitor_session_cookie(): void
    {
        // Valeur exacte reçue par le navigateur dans Set-Cookie (avant correctif : chiffrée,
        // donc illisible par le groupe « api » → nouvelle session à chaque beacon).
        $browserValue = $this->get('/')->getCookie('nasande_sid', false)->getValue();

        // withCredentials : comme fetch(credentials: 'same-origin') / sendBeacon dans le navigateur.
        $this->withCredentials()
            ->withUnencryptedCookie('nasande_sid', $browserValue)
            ->postJson('/api/behavior/beacon', ['events' => [['type' => 'scroll_depth', 'payload' => ['percent' => 50]]]])
            ->assertNoContent();

        $this->assertSame(1, VisitorSession::count(), 'le beacon ne doit pas créer une nouvelle session');
        $this->assertSame(VisitorSession::firstOrFail()->id, BehaviorEvent::where('type', 'scroll_depth')->value('session_id'));
    }

    public function test_beacon_rejects_unknown_event_types(): void
    {
        $this->postJson('/api/behavior/beacon', ['events' => [['type' => 'purchase_completed']]])
            ->assertUnprocessable();

        $this->assertSame(0, BehaviorEvent::count());
    }

    public function test_beacon_keeps_only_whitelisted_bounded_fields(): void
    {
        $this->postJson('/api/behavior/beacon', ['events' => [[
            'type' => 'scroll_depth',
            'payload' => ['percent' => 999, 'email' => 'x@y.z', 'nested' => ['a' => str_repeat('A', 5000)]],
        ]]])->assertNoContent();

        $this->assertSame(['percent' => 100], BehaviorEvent::firstOrFail()->payload);
    }

    public function test_beacon_ignores_unknown_product_ids(): void
    {
        $this->postJson('/api/behavior/beacon', ['events' => [['type' => 'rage_click', 'product_id' => 999999]]])
            ->assertNoContent();

        $this->assertNull(BehaviorEvent::firstOrFail()->product_id);
    }

    public function test_beacon_rejects_oversized_bodies(): void
    {
        $events = array_fill(0, 20, ['type' => 'rage_click', 'payload' => ['pad' => str_repeat('x', 2000)]]);

        $this->postJson('/api/behavior/beacon', ['events' => $events])->assertStatus(413);
        $this->assertSame(0, BehaviorEvent::count());
    }

    public function test_beacon_is_rate_limited(): void
    {
        config(['behavior.beacon.per_minute' => 3]);
        $body = ['events' => [['type' => 'rage_click']]];

        for ($i = 0; $i < 3; $i++) {
            $this->postJson('/api/behavior/beacon', $body)->assertNoContent();
        }
        $this->postJson('/api/behavior/beacon', $body)->assertStatus(429);
    }

    public function test_beacon_stores_sanitized_same_site_referer_only(): void
    {
        $this->withHeader('Referer', 'http://localhost/recherche?q=merlot&email=a@b.cg&token=secret')
            ->postJson('http://localhost/api/behavior/beacon', ['events' => [['type' => 'rage_click']]]);
        $this->withHeader('Referer', 'https://evil.example/phish?x=1')
            ->postJson('http://localhost/api/behavior/beacon', ['events' => [['type' => 'rage_click']]]);

        $urls = BehaviorEvent::orderBy('id')->pluck('url')->all();
        $this->assertSame('/recherche?q=merlot', $urls[0]);
        $this->assertNull($urls[1]);
    }

    public function test_order_page_url_is_masked_in_tracking(): void
    {
        $this->assertSame('/commande/:uuid', TrackedUrl::sanitize('https://nasande.test/commande/3f1c2a9e-1111-4222-8333-444455556666'));
    }

    public function test_page_view_tracking_drops_sensitive_query_parameters(): void
    {
        $this->get('/vins?tri=prix-asc&email=client@test.cg&utm_source=fb');

        $url = BehaviorEvent::where('type', 'page_view')->latest('id')->value('url');
        $this->assertSame('/vins?tri=prix-asc&utm_source=fb', $url);
    }
}
