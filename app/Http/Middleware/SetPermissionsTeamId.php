<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Define o team_id do Spatie Permission como o tenant atual (roles por empresa).
 */
class SetPermissionsTeamId
{
    public function handle(Request $request, Closure $next): Response
    {
        if (tenancy()->initialized && config('permission.teams')) {
            setPermissionsTeamId(tenant('id'));
        }

        return $next($request);
    }
}
