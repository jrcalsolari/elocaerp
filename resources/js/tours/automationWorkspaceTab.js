/** Evento interno para o tour trocar abas sem depender de clique no DOM (driver.js bloqueia pointer-events). */
export const AUTOMATION_WORKSPACE_TAB_EVENT = 'gestaohub:automation-workspace-tab';

export function requestAutomationWorkspaceTab(tabId) {
    window.dispatchEvent(
        new CustomEvent(AUTOMATION_WORKSPACE_TAB_EVENT, {
            detail: tabId,
        }),
    );
}