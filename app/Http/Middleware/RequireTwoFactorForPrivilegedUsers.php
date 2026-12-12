<?php

namespace App\Http\Middleware;

use App\Support\Authorization\SystemRoles;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class RequireTwoFactorForPrivilegedUsers
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! config('security.require_2fa_for_privileged', false)) {
            return $next($request);
        }

        $user = $request->user();

        if ($user === null) {
            return $next($request);
        }

        $isPrivileged = $user->isMaster()
            || $user->hasRole(SystemRoles::SUPER)
            || $user->hasRole(SystemRoles::ADMIN);

        if (! $isPrivileged || $user->two_factor_confirmed_at !== null) {
            return $next($request);
        }

        if ($request->routeIs('profile.*', 'logout', 'password.*', 'verification.*')) {
            return $next($request);
        }

        return redirect()->route('profile.edit')
            ->with('warning', 'Configure a autenticação em dois fatores para continuar.');
    }
}
