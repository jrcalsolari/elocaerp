import { getTopmostOverlayRoot } from '@/tours/selectors';

/** Mapeia grupo do catálogo para id de aba quando diferem. */
const GROUP_TAB_ALIASES = {
    identificacao: 'dados',
    valores: 'lancamento',
    datas: 'lancamento',
    observacoes: 'outras',
};

export function resolveTabIdForGroup(groupId) {
    return GROUP_TAB_ALIASES[groupId] ?? groupId;
}

export function activateTab(tabId) {
    if (!tabId) {
        return;
    }

    const overlay = getTopmostOverlayRoot();
    const scope = overlay ?? document;
    const tabButton = scope.querySelector(`[data-tab-id="${tabId}"]`);

    tabButton?.click();
}

export function activateTabForGroup(groupId) {
    activateTab(resolveTabIdForGroup(groupId));
}
