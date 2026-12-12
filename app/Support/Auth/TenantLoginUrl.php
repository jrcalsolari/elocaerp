<?php

namespace App\Support\Auth;

use App\Models\Domain;
use App\Models\User;
use Illuminate\Http\Request;

class TenantLoginUrl
{
    public static function for(?User $user, Request $request): string
    {
        $domain = self::domainFor($user);

        if ($domain === '') {
            return '';
        }

        $scheme = $request->getScheme() ?: 'https';
        $port = (int) $request->getPort();
        $suffix = in_array($port, [80, 443, 0], true) ? '' : ":{$port}";

        return "{$scheme}://{$domain}{$suffix}";
    }

    public static function domainFor(?User $user): string
    {
        $central = config('tenancy.central_domains', []);

        if ($user) {
            $fromUser = $user->tenants()
                ->with('domains')
                ->get()
                ->flatMap(fn ($tenant) => $tenant->domains->pluck('domain'))
                ->reject(fn ($domain) => in_array($domain, $central, true))
                ->sortBy(fn ($domain, $index) => $index)
                ->first();

            if (is_string($fromUser) && $fromUser !== '') {
                return $fromUser;
            }
        }

        $fromCatalog = Domain::query()
            ->whereNotIn('domain', $central)
            ->orderByRaw('CASE WHEN tenant_id = ? THEN 0 ELSE 1 END', ['demo'])
            ->value('domain');

        return is_string($fromCatalog) && $fromCatalog !== ''
            ? $fromCatalog
            : '';
    }
}
