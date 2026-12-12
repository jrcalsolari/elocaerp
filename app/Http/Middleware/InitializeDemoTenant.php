<?php

namespace App\Http\Middleware;

use App\Models\Domain;
use App\Models\Tenant;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Inicializa tenancy pelo domínio do tenant (ex.: demo.localhost).
 * Em ambiente de testes, mantém fallback para o tenant demo em hosts centrais.
 */
class InitializeDemoTenant
{
    public function handle(Request $request, Closure $next): Response
    {
        if (tenancy()->initialized) {
            return $next($request);
        }

        $host = $request->getHost();

        $tenantHostHeader = $request->header('X-LocERP-Tenant-Host');
        if (is_string($tenantHostHeader) && $tenantHostHeader !== '') {
            $host = strtolower(trim($tenantHostHeader));
        }

        $domain = Domain::query()->where('domain', $host)->first();

        if ($domain) {
            tenancy()->initialize($domain->tenant);

            return $next($request);
        }

        if (app()->environment('testing') && in_array($host, config('tenancy.central_domains'), true)) {
            $tenant = Tenant::query()->find('demo') ?? Tenant::query()->first();

            if ($tenant) {
                tenancy()->initialize($tenant);
            }
        }

        return $next($request);
    }
}
