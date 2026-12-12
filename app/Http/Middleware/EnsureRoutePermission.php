<?php

namespace App\Http\Middleware;

use App\Authorization\RoutePermissionHeuristics;
use App\Authorization\RoutePermissionResolver;
use App\Support\Authorization\PermissionChecker;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureRoutePermission
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user === null) {
            return $next($request);
        }

        if ($user->isMaster()) {
            return $next($request);
        }

        $routeName = $request->route()?->getName();

        if (is_string($routeName) && RoutePermissionHeuristics::isAllowlisted($routeName)) {
            return $next($request);
        }

        $permission = RoutePermissionResolver::permissionFor($routeName);

        if ($permission === null) {
            if ($routeName !== null && $routeName !== '') {
                abort(403, 'Rota sem permissão mapeada.');
            }

            return $next($request);
        }

        if (! PermissionChecker::userCan($user, $permission)) {
            abort(403);
        }

        return $next($request);
    }
}
