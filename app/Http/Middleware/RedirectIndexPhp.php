<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * « /index.php » et « /index.php/<chemin> » affichaient les mêmes pages que les adresses
 * normales, chacune se déclarant canonique : contenu dupliqué pour les moteurs de recherche
 * (liens hérités de l'ancien site). Redirection permanente vers l'adresse sans index.php,
 * paramètres conservés.
 *
 * Seulement en GET et HEAD : une redirection 301 transformerait un POST (webhook,
 * formulaire) en GET.
 */
final class RedirectIndexPhp
{
    public function handle(Request $request, Closure $next): Response
    {
        $uri = $request->getRequestUri();

        if (! in_array($request->getMethod(), ['GET', 'HEAD'], true)
            || preg_match('#^/index\.php(?=/|\?|$)#i', $uri) !== 1) {
            return $next($request);
        }

        // URL absolue construite à la main : url() inclurait /index.php (base de la requête).
        $target = preg_replace('#^/index\.php/*#i', '/', $uri) ?? '/';

        return new RedirectResponse($request->getSchemeAndHttpHost().$target, 301);
    }
}
