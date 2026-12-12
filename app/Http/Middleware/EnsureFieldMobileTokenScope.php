<?php

namespace App\Http\Middleware;

use App\Models\Sanctum\PersonalAccessToken;
use App\Support\Field\ManagerMobileRouteAllowlist;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Contém o raio de tokens mobile emitidos por /api/v1/auth/token (abilities field-mobile ou manager-mobile).
 * Tokens com ability genérica {@see api} (perfil web) não passam por este middleware.
 */
class EnsureFieldMobileTokenScope
{
    /**
     * @var list<string>
     */
    private array $alwaysAllowed = ['api.auth.me', 'api.auth.token.destroy'];

    public function handle(Request $request, Closure $next): Response
    {
        $token = $request->user()?->sanctumAccessToken ?? null;

        if (! $token instanceof PersonalAccessToken) {
            $bearer = $request->bearerToken();
            if ($bearer) {
                $token = PersonalAccessToken::findToken($bearer);
            }
        }

        if (! $token instanceof PersonalAccessToken || $token->can('api')) {
            return $next($request);
        }

        $routeName = $request->route()?->getName() ?? '';

        if ($token->can('manager-mobile')) {
            if (ManagerMobileRouteAllowlist::allows($routeName)) {
                return $next($request);
            }

            abort(403, 'Token restrito ao aplicativo Despacho (gestor).');
        }

        if (! $token->can('field-mobile')) {
            return $next($request);
        }

        if (str_starts_with($routeName, 'api.field.') || in_array($routeName, $this->alwaysAllowed, true)) {
            return $next($request);
        }

        if ($routeName === 'api.cockpit.metrics' && $request->query('tab') === 'campo') {
            return $next($request);
        }

        abort(403, 'Token restrito ao aplicativo de campo.');
    }
}
