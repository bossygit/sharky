<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Illuminate\Http\Middleware\TrustProxies;

/**
 * Proxies de confiance pilotés par configuration (SEC-04).
 *
 * TRUSTED_PROXIES :
 *  - vide (défaut) : aucun proxy de confiance → X-Forwarded-* ignorés (hébergement
 *    sans reverse proxy, ex. Planethoster) : l'IP client ne peut pas être falsifiée ;
 *  - "*" : le pair TCP direct est de confiance (plateforme dont l'application n'est
 *    joignable QUE via son proxy, ex. Render) ;
 *  - liste "10.0.0.1,10.0.0.0/8" : proxies explicitement autorisés.
 *
 * Lu à chaque requête (compatible `config:cache`), contrairement à un env() dans bootstrap/app.php.
 */
class TrustConfiguredProxies extends TrustProxies
{
    protected function proxies()
    {
        $configured = trim((string) config('app.trusted_proxies', ''));

        if ($configured === '') {
            return null;
        }
        if ($configured === '*') {
            return '*';
        }

        return array_values(array_filter(array_map('trim', explode(',', $configured))));
    }
}
