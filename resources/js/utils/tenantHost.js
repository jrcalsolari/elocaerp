/** Host de tenant: `{identificador}.{TENANCY_TENANT_DOMAIN_SUFFIX}`. */

export function tenantDomainSuffix(pageProps) {
    return (
        pageProps?.tenancy?.tenantDomainSuffix ||
        (typeof import.meta !== 'undefined' && import.meta.env?.VITE_TENANT_DOMAIN_SUFFIX) ||
        'localhost'
    );
}

export function tenantHostForId(tenantId, suffix) {
    const id = String(tenantId ?? '').trim().toLowerCase();

    if (!id || !suffix) {
        return '';
    }

    return `${id}.${suffix}`;
}