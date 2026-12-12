const STORAGE_KEY = 'gestaohub.pendingWorkspaceModal';
export const WORKSPACE_MODAL_QUEUED_EVENT = 'workspace-modal:queued';

const PRODUCT_MODAL_RELOAD_ONLY = [
    'modalProps',
    'assets',
    'assetFilters',
    'assetTqlSchema',
    'assetFieldLabels',
    'assetWarehouses',
    'assetBranches',
    'assetTypes',
    'assetRequiredFields',
    'assetCustomFieldDefinitions',
    'assetStatusCatalog',
    'assetModalProps',
    'productLabels',
    'printConfigs',
    'labelFieldCatalog',
];

export function modalReloadOnlyForRoute(routeName) {
    if (routeName === 'products.index') {
        return PRODUCT_MODAL_RELOAD_ONLY;
    }

    return ['modalProps'];
}

export function queueWorkspaceModal({ routeName, type, recordId, reloadOnly = null, data = null }) {
    const payload = {
        routeName,
        type,
        recordId,
        reloadOnly: reloadOnly ?? modalReloadOnlyForRoute(routeName),
        ...(data && typeof data === 'object' ? { data } : {}),
    };

    sessionStorage.setItem(STORAGE_KEY, JSON.stringify(payload));
    window.dispatchEvent(new CustomEvent(WORKSPACE_MODAL_QUEUED_EVENT, { detail: payload }));
}

export function readWorkspaceModalFromSearch(search = typeof window !== 'undefined' ? window.location.search : '') {
    const query = search.startsWith('?') || search === '' ? search : `?${search}`;
    const params = new URLSearchParams(query);
    const type = params.get('_modal');

    if (!type) {
        return null;
    }

    const recordId = params.get('_record');

    return {
        type,
        recordId: recordId || null,
    };
}

export function consumeQueuedWorkspaceModal(routeName) {
    const raw = sessionStorage.getItem(STORAGE_KEY);

    if (!raw) {
        return null;
    }

    try {
        const payload = JSON.parse(raw);

        if (payload?.routeName !== routeName) {
            return null;
        }

        sessionStorage.removeItem(STORAGE_KEY);

        return payload;
    } catch {
        sessionStorage.removeItem(STORAGE_KEY);

        return null;
    }
}
