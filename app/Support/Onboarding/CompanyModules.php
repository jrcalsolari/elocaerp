<?php

namespace App\Support\Onboarding;

use App\Services\Organization\CompanyOnboardingService;

/**
 * Atalho para checar módulos contratados da empresa atual (tenant inicializado).
 * Sem tenant ou empresa legada sem restrição = tudo habilitado.
 */
final class CompanyModules
{
    /**
     * @return list<string>|null null = sem restrição
     */
    public static function enabled(): ?array
    {
        if (! tenancy()->initialized) {
            return null;
        }

        return app(CompanyOnboardingService::class)->enabledModules();
    }

    /**
     * Algum dos módulos está habilitado?
     *
     * @param  string|list<string>  $modules
     */
    public static function has(string|array $modules): bool
    {
        $modules = is_array($modules) ? $modules : [$modules];

        if ($modules === []) {
            return true;
        }

        return CompanyModuleCatalog::anyModuleEnabled(self::enabled(), $modules);
    }

    public static function routeAllowed(?string $routeName): bool
    {
        return CompanyModuleCatalog::isRouteAllowed($routeName, self::enabled());
    }
}
