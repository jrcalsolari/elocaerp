<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\Response;

/**
 * A UI e o OpenAPI do Scramble ficam atrás de sessão web.
 * Visitante é enviado ao login; usuário autenticado precisa do gate viewApiDocs.
 */
class EnsureApiDocumentationAccess
{
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->user() === null) {
            return redirect()->guest(route('login'));
        }

        if (! Gate::allows('viewApiDocs')) {
            abort(403);
        }

        return $next($request);
    }
}
