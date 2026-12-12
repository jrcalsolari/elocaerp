<?php

namespace App\Http\Middleware;

use App\Services\Organization\CompanyOnboardingService;
use App\Support\Onboarding\CompanyModuleCatalog;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureCompanyModuleEnabled
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! tenancy()->initialized) {
            return $next($request);
        }

        $routeName = $request->route()?->getName();

        if (! is_string($routeName) || $routeName === '') {
            return $next($request);
        }

        $onboarding = app(CompanyOnboardingService::class);
        $enabled = $onboarding->enabledModules();

        if ($enabled === null) {
            return $next($request);
        }

        if (CompanyModuleCatalog::isRouteAllowed($routeName, $enabled)) {
            return $next($request);
        }

        if ($request->expectsJson()) {
            return response()->json([
                'message' => 'Esta função não está ativa para sua empresa. Ative em Configurações → O que usamos aqui.',
            ], 403);
        }

        return redirect()
            ->route('cockpit.index')
            ->with('error', 'Esta função não está ativa para sua empresa. Ative em Configurações → O que usamos aqui.');
    }
}
