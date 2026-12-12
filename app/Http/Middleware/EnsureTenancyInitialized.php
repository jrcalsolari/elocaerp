<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureTenancyInitialized
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! tenancy()->initialized) {
            abort(404, 'Empresa não identificada. Acesse pelo endereço da sua empresa.');
        }

        return $next($request);
    }
}
