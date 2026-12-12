const ROUTE_ALIASES = {
    dashboard: 'cockpit.index',
    'cockpit.tabs.show': 'cockpit.index',
    'cockpit.drilldown': 'cockpit.index',
};

/** Rotas que abrem em modal fullscreen (não são listagens). */
const MODAL_ROUTE_PATTERN = /\.(create|edit|show|wizard)$/;

const LIST_ONLY_ROUTES = new Set([
    'profile.edit',
    'profile.api-tokens.index',
    'construtor.studio.show',
    'construtor.pages.show',
    'cockpit.tabs.show',
    'cockpit.drilldown',
]);

/**
 * Ferramentas / ações que não seguem create|edit|show, mas também não viram aba.
 * Só o clique no menu deve abrir aba de workspace.
 */
const ACTION_MODAL_PARENTS = {
    'fiscal.simulator.index': 'fiscal.tax-groups.index',
    'password.confirm': 'profile.api-tokens.index',
};

export function isFormModalRoute(routeName) {
    if (!routeName || LIST_ONLY_ROUTES.has(routeName)) {
        return false;
    }

    if (ACTION_MODAL_PARENTS[routeName]) {
        return true;
    }

    return MODAL_ROUTE_PATTERN.test(routeName);
}

/** Rota de workspace (aba) — modais mapeiam para a listagem pai, nunca viram aba própria. */
export function resolveWorkspaceRoute(routeName) {
    if (!routeName || isFormModalRoute(routeName)) {
        return guessModalParentRoute(routeName);
    }

    return ROUTE_ALIASES[routeName] ?? routeName;
}

/** Compara rotas de workspace (considera aliases como dashboard → cockpit). */
export function workspaceRoutesMatch(routeA, routeB) {
    if (!routeA || !routeB) {
        return false;
    }

    return resolveWorkspaceRoute(routeA) === resolveWorkspaceRoute(routeB);
}

/** Rota index provável para voltar ao fechar um modal de formulário. */
export function guessModalParentRoute(routeName) {
    if (!routeName) {
        return 'cockpit.index';
    }

    if (ACTION_MODAL_PARENTS[routeName]) {
        return ACTION_MODAL_PARENTS[routeName];
    }

    if (routeName === 'commercial.rentals.create' || routeName === 'commercial.rentals.index') {
        return 'commercial.rentals.index';
    }

    if (routeName === 'commercial.quotations.create' || routeName === 'commercial.quotations.index') {
        return 'commercial.quotations.index';
    }

    if (routeName === 'commercial.documents.index') {
        return 'commercial.rentals.index';
    }

    if (routeName.endsWith('.create')) {
        return routeName.replace(/\.create$/, '.index');
    }

    if (routeName.endsWith('.edit')) {
        return routeName.replace(/\.edit$/, '.index');
    }

    if (routeName.endsWith('.show')) {
        return routeName.replace(/\.show$/, '.index');
    }

    if (routeName.endsWith('.wizard')) {
        return routeName.replace(/\.[^.]+$/, '.index');
    }

    return 'cockpit.index';
}
