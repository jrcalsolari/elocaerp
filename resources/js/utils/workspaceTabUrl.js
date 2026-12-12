/**
 * URL visível das abas de workspace — só o path (estilo vue-router-tab).
 * Filtros/paginação/modais ficam no cache Inertia + request data (`preserveUrl`),
 * nunca na barra de endereço.
 * @see https://github.com/bhuh12/vue-router-tab
 */

/** Mantém só path (+ hash) na barra — filtros/paginação ficam no POST inertia.workspace. */
export function stripWorkspaceAddressQuery() {
    if (typeof window === 'undefined' || !window.location.search) {
        return;
    }

    const next = `${window.location.pathname}${window.location.hash || ''}`;
    window.history.replaceState(window.history.state, '', next);
}

export function construtorPublishedPageSlugFromPath(hrefOrPath) {
    const path = workspacePathname(hrefOrPath);

    const match = path.match(/\/construtor\/p\/([^/?#]+)/);

    return match?.[1] ?? null;
}

/** Uma aba de workspace por tela publicada (`construtor.page.{slug}`). */
export function construtorPublishedPageTabKey(hrefOrSlug) {
    if (!hrefOrSlug) {
        return null;
    }

    const slug = String(hrefOrSlug).includes('/')
        ? construtorPublishedPageSlugFromPath(hrefOrSlug)
        : hrefOrSlug;

    return slug ? `construtor.page.${slug}` : null;
}

export function workspacePathname(hrefOrPath = typeof window !== 'undefined' ? window.location.pathname : '/') {
    if (!hrefOrPath) {
        return '/';
    }

    try {
        const url = new URL(hrefOrPath, typeof window !== 'undefined' ? window.location.origin : 'http://localhost');

        return url.pathname || '/';
    } catch {
        const path = String(hrefOrPath).split('?')[0].split('#')[0];

        return path || '/';
    }
}

/** Remove vazios e defaults de listagem para não poluir requests. */
export function compactListQuery(data = {}) {
    const out = {};

    Object.entries(data).forEach(([key, value]) => {
        if (value === null || value === undefined || value === '') {
            return;
        }

        if (typeof value === 'object' && !Array.isArray(value) && Object.keys(value).length === 0) {
            return;
        }

        if (key === 'view' && value === 'table') {
            return;
        }

        if (key === 'page' && (value === 1 || value === '1')) {
            return;
        }

        if (key === 'files_page' && (value === 1 || value === '1')) {
            return;
        }

        if (key === 'files_state' && (value === 'all' || value === '')) {
            return;
        }

        if (key === 'diagnostic_page' && (value === 1 || value === '1')) {
            return;
        }

        if (key === 'proposals_page' && (value === 1 || value === '1')) {
            return;
        }

        if (key === 'proposals_history_page' && (value === 1 || value === '1')) {
            return;
        }

        out[key] = value;
    });

    return out;
}
