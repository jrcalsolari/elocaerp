<?php

namespace App\Support\Field;

/**
 * Rotas permitidas para tokens Sanctum com ability {@see manager-mobile} (app Despacho).
 * Cada rota continua sujeita a {@see route.permission} e policies do usuário.
 */
final class ManagerMobileRouteAllowlist
{
    /**
     * @var list<string>
     */
    private const EXACT = [
        'api.auth.me',
        'api.auth.token.destroy',
        'api.cockpit.metrics',
        'api.cockpit.drilldown',
        'api.stock-balances.index',
        'api.stock-movements.index',
    ];

    /**
     * @var list<string>
     */
    private const PREFIXES = [
        'api.field.',
        'api.partners.clients.',
        'api.partners.leads.',
        'api.commercial-documents.',
        'api.financial-titles.',
        'api.fiscal-documents.',
        'api.products.',
        'api.payment-methods.',
        'api.branches.',
        'api.lookups.',
        'api.brazilian.',
        'api.status-definitions.',
        'api.price-tables.',
    ];

    public static function allows(string $routeName): bool
    {
        if ($routeName === '' || in_array($routeName, self::EXACT, true)) {
            return $routeName !== '';
        }

        foreach (self::PREFIXES as $prefix) {
            if (str_starts_with($routeName, $prefix)) {
                return true;
            }
        }

        return false;
    }
}
