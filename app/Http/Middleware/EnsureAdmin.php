<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Accès au back-office : tout rôle autre que « customer ».
 * Les droits fins sont vérifiés par route via les Gates (`can:<capacité>`).
 */
class EnsureAdmin
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user) {
            if ($request->expectsJson()) {
                abort(401);
            }

            return redirect()->route('admin.login');
        }

        if (! $user->hasBackOfficeAccess()) {
            abort(403, 'Accès au back-office non autorisé.');
        }

        return $next($request);
    }
}
