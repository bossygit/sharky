<?php

declare(strict_types=1);

namespace App\Modules\Behavior\Domain\Services;

/**
 * Réduit une URL à ce qui est utile à l'analyse, sans donnée sensible (TRK-01, ORD-02) :
 *  - seules les URLs du site sont conservées (hôte attendu) ;
 *  - paramètres de requête en liste blanche (config behavior.url_query_whitelist) ;
 *  - identifiants à capacité masqués (/commande/{uuid} → /commande/:uuid) ;
 *  - longueur bornée.
 */
final class TrackedUrl
{
    private const MAX_LENGTH = 2048;

    public static function sanitize(?string $url, ?string $expectedHost = null): ?string
    {
        if ($url === null || trim($url) === '') {
            return null;
        }

        $parts = parse_url($url);
        if ($parts === false) {
            return null;
        }

        if (isset($parts['host']) && $expectedHost !== null && strcasecmp($parts['host'], $expectedHost) !== 0) {
            return null;
        }

        $path = $parts['path'] ?? '/';
        $path = (string) preg_replace('#^/commande/[^/]+#', '/commande/:uuid', $path);

        $query = [];
        if (isset($parts['query'])) {
            parse_str($parts['query'], $params);
            $allowed = array_flip((array) config('behavior.url_query_whitelist', []));
            foreach ($params as $key => $value) {
                if (isset($allowed[$key]) && is_scalar($value)) {
                    $query[$key] = mb_substr((string) $value, 0, 200);
                }
            }
        }

        $result = $path.($query === [] ? '' : '?'.http_build_query($query));

        return mb_substr($result, 0, self::MAX_LENGTH);
    }
}
