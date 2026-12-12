<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureUserBelongsToTenant
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user === null) {
            return $next($request);
        }

        if (! tenancy()->initialized) {
            return $next($request);
        }

        if ($user->canAccessTenant(tenant())) {
            return $next($request);
        }

        abort(403, 'Você não tem acesso a esta empresa.');
    }
}
