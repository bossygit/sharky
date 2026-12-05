<?php

use App\Http\Middleware\EnsureAdmin;
use App\Http\Middleware\RedirectIndexPhp;
use App\Http\Middleware\TrackingMiddleware;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // Avant le routage : /index.php/<chemin> → /<chemin> (contenu dupliqué, SEO).
        $middleware->prepend(RedirectIndexPhp::class);
        $middleware->alias([
            'admin' => EnsureAdmin::class,
        ]);
        // TRK-01 : l'identifiant visiteur (UUID aléatoire, sans privilège) reste en clair
        // pour être lu aussi par le beacon (groupe « api », sans déchiffrement des cookies).
        $middleware->encryptCookies(except: ['nasande_sid']);
        $middleware->validateCsrfTokens(except: [
            'webhooks/payments/*',
        ]);
        $middleware->redirectGuestsTo('/admin/login');
        $middleware->web(append: [
            TrackingMiddleware::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        //
    })->create();
