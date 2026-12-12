export const MODULE_KEYS = [
    'sales',
    'rentals',
    'purchases',
    'stock',
    'financial',
    'nfe',
    'nfce',
    'nfse',
    'tickets',
    'service_orders',
    'field',
];

/**
 * Regras rota → módulo vêm do backend (`CompanyModuleCatalog::routeRules()` via `companyModules.routeRules`),
 * fonte única para menu, Ctrl+K, abas e bloqueio de rota no servidor.
 */
export function expandEnabledModules(enabled = []) {
    const set = new Set(enabled);

    if (set.has('sales') || set.has('rentals') || set.has('purchases')) {
        set.add('stock');
    }

    return MODULE_KEYS.filter((key) => set.has(key));
}

function modulesRequiredForRoute(routeName, routeRules) {
    for (const rule of routeRules ?? []) {
        if (routeName.startsWith(rule.prefix)) {
            return rule.modules ?? [];
        }
    }

    return [];
}

/**
 * @param {string|null|undefined} routeName
 * @param {{ restricted?: boolean, enabled?: string[]|null, routeRules?: {prefix: string, modules: string[]}[], alwaysAllowedRoutes?: string[] }|null} companyModules
 */
export function isCompanyRouteAllowed(routeName, companyModules) {
    if (!companyModules?.restricted || !routeName) {
        return true;
    }

    if ((companyModules.alwaysAllowedRoutes ?? []).includes(routeName)) {
        return true;
    }

    const required = modulesRequiredForRoute(routeName, companyModules.routeRules);

    if (required.length === 0) {
        return true;
    }

    const enabled = new Set(expandEnabledModules(companyModules.enabled ?? []));

    return required.some((module) => enabled.has(module));
}

/**
 * Algum dos módulos está habilitado? (sem restrição = sempre true)
 *
 * @param {object|null} companyModules
 * @param {string[]} modules
 */
export function hasAnyCompanyModule(companyModules, modules) {
    if (!companyModules?.restricted) {
        return true;
    }

    const enabled = new Set(expandEnabledModules(companyModules.enabled ?? []));

    return modules.some((module) => enabled.has(module));
}

export function flattenSelectedModules(catalogSelection) {
    const keys = new Set();

    for (const card of catalogSelection) {
        if (card.children?.length) {
            for (const child of card.children) {
                if (child.checked) {
                    keys.add(child.key);
                }
            }
        } else if (card.checked) {
            keys.add(card.key);
        }
    }

    return [...keys];
}