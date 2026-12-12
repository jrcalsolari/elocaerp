/** Seletores estáveis para âncoras do tour. */
export const TOUR = {
    listToolbar: '[data-tour="tour-list-toolbar"]',
    search: '[data-tour="tour-search"]',
    filters: '[data-tour="tour-filters"]',
    columns: '[data-tour="tour-columns"]',
    export: '[data-tour="tour-more-actions"]',
    create: '[data-tour="tour-create"]',
    bulk: '[data-tour="tour-bulk"]',
    table: '[data-tour="tour-table"]',
    tableHead: '[data-tour="tour-table-head"]',
    pagination: '[data-tour="tour-pagination"]',
    rowActions: '[data-tour="tour-row-actions"]',
    summaryCards: '[data-tour="tour-summary-cards"]',
    modalTitle: '[data-tour="tour-modal-title"]',
    modalTabs: '[data-tour="tour-modal-tabs"]',
    modalBody: '[data-tour="tour-modal-body"]',
    modalActions: '[data-tour="tour-modal-actions"]',
    sidebar: '[data-tour="tour-sidebar"]',
    tabs: '[data-tour="tour-tabs"]',
    header: '[data-tour="tour-header"]',
    commandPalette: '[data-tour="tour-command-palette"]',
    cockpitWidgets: '[data-tour="tour-cockpit-widgets"]',
    screen: '[data-tour-surface="screen"]',
    overlay: '[data-tour-surface="overlay"]',
    confirm: '[data-tour-surface="confirm"]',
};

function isElementVisible(element) {
    if (!element) {
        return false;
    }

    const style = window.getComputedStyle(element);
    if (style.display === 'none' || style.visibility === 'hidden') {
        return false;
    }

    const rect = element.getBoundingClientRect();
    return rect.width > 0 && rect.height > 0;
}

export function getActiveWorkspaceTab() {
    return document.querySelector('[data-workspace-tab]:not(.hidden)');
}

export function getTopmostOverlayRoot() {
    const overlays = Array.from(document.querySelectorAll(TOUR.overlay)).filter(isElementVisible);
    return overlays.at(-1) ?? null;
}

function getConfirmRoot() {
    const confirm = document.querySelector(TOUR.confirm);
    return confirm && isElementVisible(confirm) ? confirm : null;
}

/**
 * Resolve âncora visível — prioriza overlay/modal aberto, depois aba de workspace ativa.
 * Evita pegar elementos de abas ocultas (keep-alive).
 */
export function queryTour(selector) {
    const confirmRoot = getConfirmRoot();
    if (confirmRoot && confirmRoot.matches(selector)) {
        return confirmRoot;
    }

    const overlayRoot = getTopmostOverlayRoot();
    if (overlayRoot) {
        const inOverlay = overlayRoot.querySelector(selector);
        if (inOverlay && isElementVisible(inOverlay)) {
            return inOverlay;
        }
    }

    const activeTab = getActiveWorkspaceTab();
    if (activeTab) {
        const inTab = activeTab.querySelector(selector);
        if (inTab && isElementVisible(inTab)) {
            return inTab;
        }
    }

    return Array.from(document.querySelectorAll(selector)).find(isElementVisible) ?? null;
}

export function tourTarget(selector) {
    return () => queryTour(selector);
}
