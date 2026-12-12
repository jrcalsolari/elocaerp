import { hasAnyCompanyModule, isCompanyRouteAllowed } from '@/config/companyModules';
import { usePage } from '@inertiajs/react';
import { useMemo } from 'react';

/**
 * Módulos contratados pela empresa (props `companyModules`). Sem restrição = tudo habilitado.
 *
 * @returns {{ has: (modules: string|string[]) => boolean, routeAllowed: (routeName: string) => boolean, restricted: boolean }}
 */
export function useCompanyModules() {
    const companyModules = usePage().props.companyModules ?? null;

    return useMemo(
        () => ({
            restricted: Boolean(companyModules?.restricted),
            has: (modules) => hasAnyCompanyModule(companyModules, Array.isArray(modules) ? modules : [modules]),
            routeAllowed: (routeName) => isCompanyRouteAllowed(routeName, companyModules),
        }),
        [companyModules],
    );
}
