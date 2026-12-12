import { router } from '@inertiajs/react';
import { queueWorkspaceModal } from '@/utils/pendingWorkspaceModal';
import { compactListQuery, workspacePathname } from '@/utils/workspaceTabUrl';

/**
 * Partial reload Inertia — só POST /inertia/workspace (body), nunca query na barra.
 * @see https://github.com/bhuh12/vue-router-tab
 */

function visitOptions(only, options = {}) {
    const { onFinish, headers, ...rest } = options;
    const visiblePath =
        typeof window !== 'undefined' ? workspacePathname(window.location.pathname) : '/';

    return {
        preserveState: true,
        preserveScroll: true,
        preserveUrl: true,
        replace: true,
        only,
        ...rest,
        headers: {
            'X-Workspace-Visible-Url': visiblePath,
            ...(headers ?? {}),
        },
        onFinish: (...args) => {
            onFinish?.(...args);
        },
    };
}

export function inertiaWorkspaceVisit(data, only, options = {}) {
    const targetRoute = typeof route === 'function' ? route().current() : null;

    if (!targetRoute) {
        return false;
    }

    try {
        router.post(
            route('inertia.workspace'),
            { ...data, _target_route: targetRoute },
            visitOptions(only, options),
        );

        return true;
    } catch (error) {
        if (import.meta.env.DEV) {
            console.error('[workspace] Falha ao chamar inertia.workspace', error);
        }

        return false;
    }
}

export function reloadModalProps(data, only = ['modalProps'], options = {}) {
    if (!inertiaWorkspaceVisit(data, only, options)) {
        if (import.meta.env.DEV) {
            console.error('[workspace] reloadModalProps: inertia.workspace indisponível.', { data, only });
        }
    }
}

export function reloadListData(data, only, options = {}) {
    if (!inertiaWorkspaceVisit(compactListQuery(data), only, options)) {
        if (import.meta.env.DEV) {
            console.error('[workspace] reloadListData: inertia.workspace indisponível.', { data, only });
        }
    }
}

/** Partial reload genérico (form create, contexto dinâmico, etc.). */
export function reloadWorkspacePartial(data, only, options = {}) {
    reloadListData(data, only, options);
}

/**
 * Abre listagem (path limpo) e enfileira overlay — mesmo padrão de openCommercialDocument.
 */
export function openWorkspaceListModal({ routeName, type, recordId = null }, visitOptions = {}) {
    queueWorkspaceModal({
        routeName,
        type,
        recordId,
    });

    const href = workspacePathname(route(routeName));

    router.visit(href, {
        preserveState: true,
        preserveScroll: true,
        ...visitOptions,
    });
}

/** Link legado com ?_modal= na barra: lê uma vez, limpa o endereço, não fica raspando a cada navegação. */
export function consumeLegacyWorkspaceQuery() {
    if (typeof window === 'undefined' || !window.location.search) {
        return null;
    }

    const params = new URLSearchParams(window.location.search);
    const type = params.get('_modal') ?? params.get('_asset_modal');

    if (!type) {
        return null;
    }

    const recordId = params.get('_record') ?? params.get('_asset_record');
    const modal = {
        type,
        recordId: recordId || null,
    };

    const next = `${window.location.pathname}${window.location.hash || ''}`;
    window.history.replaceState(window.history.state, '', next);

    return modal;
}
