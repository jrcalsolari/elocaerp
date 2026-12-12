<?php

namespace App\Support\Tenancy;

use App\Models\Tenant;

/**
 * Links internos do tenant. route() gera URL absoluta com o host da requisição; fora dela (fila, agendador,
 * automação) o host é o APP_URL central, e o link leva ao login central em vez da empresa.
 * Guardamos o caminho relativo e só montamos o absoluto (com o domínio da empresa) onde ele é obrigatório, como no e-mail.
 */
final class TenantUrl
{
    /** @var array<string, list<string>> domínios por empresa, para não consultar a cada notificação listada */
    private static array $tenantDomains = [];

    /**
     * Caminho relativo para links internos (domínio central, APP_URL ou domínios da empresa); externos ficam iguais.
     */
    public static function relative(?string $url, ?Tenant $tenant = null): ?string
    {
        $url = is_string($url) ? trim($url) : '';

        if ($url === '') {
            return null;
        }

        $parts = parse_url($url);

        if ($parts === false || isset($parts['scheme']) && ! isset($parts['host'])) {
            return $url;
        }

        if (! isset($parts['host'])) {
            return str_starts_with($url, '/') ? $url : '/'.ltrim($url, '/');
        }

        if (! in_array(strtolower($parts['host']), self::internalHosts($tenant), true)) {
            return $url;
        }

        return ($parts['path'] ?? '/')
            .(isset($parts['query']) ? '?'.$parts['query'] : '')
            .(isset($parts['fragment']) ? '#'.$parts['fragment'] : '');
    }

    /**
     * URL absoluta no domínio principal da empresa (para e-mail e outros canais fora do navegador).
     */
    public static function absolute(?string $url, ?Tenant $tenant = null): ?string
    {
        $tenant ??= self::currentTenant();
        $relative = self::relative($url, $tenant);

        if ($relative === null || ! str_starts_with($relative, '/')) {
            return $relative;
        }

        $host = $tenant?->primaryDomain();

        if (! is_string($host) || $host === '') {
            return url($relative);
        }

        $scheme = parse_url((string) config('app.url'), PHP_URL_SCHEME) ?: 'https';

        return $scheme.'://'.$host.$relative;
    }

    /**
     * @return list<string>
     */
    private static function internalHosts(?Tenant $tenant): array
    {
        $tenant ??= self::currentTenant();
        $hosts = [
            parse_url((string) config('app.url'), PHP_URL_HOST),
            ...(array) config('tenancy.central_domains', []),
            ...($tenant !== null ? (self::$tenantDomains[(string) $tenant->getKey()] ??= $tenant->domains()->pluck('domain')->all()) : []),
        ];

        return array_values(array_unique(array_filter(array_map(
            fn ($host) => is_string($host) ? strtolower(trim($host)) : null,
            $hosts,
        ))));
    }

    private static function currentTenant(): ?Tenant
    {
        $tenant = tenancy()->initialized ? tenant() : null;

        return $tenant instanceof Tenant ? $tenant : null;
    }
}
