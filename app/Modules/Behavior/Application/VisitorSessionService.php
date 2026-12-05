<?php

declare(strict_types=1);

namespace App\Modules\Behavior\Application;

use App\Modules\Behavior\Domain\Models\VisitorSession;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;

class VisitorSessionService
{
    public function __construct(private Request $request) {}

    private function cookieName(): string
    {
        return (string) config('behavior.visitor_cookie.name', 'nasande_sid');
    }

    /**
     * Identifiant visiteur de la requête, sans accès base (TRK-02) : cookie existant valide,
     * sinon nouvel UUID dont le cookie est mis en file pour la réponse. Un seul identifiant
     * par requête, même si plusieurs composants l'appellent.
     */
    public function identify(): string
    {
        $known = $this->request->attributes->get('visitor_id');
        if (is_string($known)) {
            return $known;
        }

        $cookie = $this->request->cookie($this->cookieName());
        if (is_string($cookie) && Str::isUuid($cookie)) {
            $id = $cookie;
        } else {
            $id = (string) Str::uuid();
            $this->queueCookie($id);
        }

        $this->request->attributes->set('visitor_id', $id);

        return $id;
    }

    /** Session visiteur persistée (créée si besoin, « vue » mise à jour au plus toutes les 5 min). */
    public function resolve(): VisitorSession
    {
        $id = $this->identify();

        $session = VisitorSession::find($id);
        if ($session) {
            $userId = Auth::id();
            if ($session->last_seen_at === null || $session->last_seen_at->lt(now()->subMinutes(5)) || ($userId && $session->user_id !== $userId)) {
                $session->last_seen_at = now();
                if ($userId) {
                    $session->user_id = $userId;
                }
                $session->save();
            }

            return $session;
        }

        // createOrFirst : deux requêtes simultanées d'un nouveau visiteur ne créent qu'une ligne.
        return VisitorSession::query()->createOrFirst(['id' => $id], [
            'user_id' => Auth::id(),
            'ip_hash' => $this->hashIp($this->request->ip()),
            'user_agent_hash' => hash('sha256', (string) $this->request->userAgent()),
            'locale' => app()->getLocale(),
            // TRK-02 : pays seulement s'il est réellement détecté ; marché cible séparé.
            'country' => $this->detectedCountry(),
            'market' => (string) config('behavior.market', 'CG'),
            'device' => $this->detectDevice(),
            'flags' => ['bot' => $this->isBot()],
            'started_at' => now(),
            'last_seen_at' => now(),
        ]);
    }

    private function queueCookie(string $id): void
    {
        // SEC-07 : Secure en HTTPS (ou forcé par SESSION_SECURE_COOKIE), HttpOnly, SameSite=Lax.
        // Le cookie n'est pas chiffré (exclu dans bootstrap/app.php) : c'est un UUID aléatoire
        // sans privilège, et il doit rester lisible par le beacon (groupe de routes « api »).
        cookie()->queue(cookie(
            name: $this->cookieName(),
            value: $id,
            minutes: 60 * 24 * (int) config('behavior.visitor_cookie.lifetime_days', 30),
            path: '/',
            domain: null,
            secure: (bool) (config('session.secure') ?? $this->request->isSecure()),
            httpOnly: true,
            raw: false,
            sameSite: 'lax',
        ));
    }

    /** Code pays ISO fourni par un CDN de confiance (config behavior.geo.country_header), sinon null. */
    private function detectedCountry(): ?string
    {
        $header = (string) config('behavior.geo.country_header', '');
        if ($header === '') {
            return null;
        }

        $value = strtoupper(trim((string) $this->request->header($header, '')));

        return preg_match('/^[A-Z]{2}$/', $value) === 1 && ! in_array($value, ['XX', 'T1'], true) ? $value : null;
    }

    public function currentId(): ?string
    {
        $id = $this->request->cookie($this->cookieName());

        return ($id && Str::isUuid($id)) ? $id : null;
    }

    private function hashIp(?string $ip): ?string
    {
        if (! $ip) {
            return null;
        }
        $salt = config('app.key');

        return hash('sha256', $ip.'|'.now()->toDateString().'|'.$salt);
    }

    private function detectDevice(): string
    {
        $ua = strtolower((string) $this->request->userAgent());
        if (str_contains($ua, 'mobile')) {
            return 'mobile';
        }
        if (str_contains($ua, 'tablet')) {
            return 'tablet';
        }

        return 'desktop';
    }

    public function isBot(): bool
    {
        $ua = strtolower((string) $this->request->userAgent());

        return (bool) preg_match('/bot|crawl|spider|slurp|facebookexternalhit|preview/i', $ua);
    }
}
