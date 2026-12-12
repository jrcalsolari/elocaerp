/**
 * Abas que entram no dropdown "Mais" do cockpit.
 * A primeira aba (Geral) nunca entra — evita duplicar o que já está no trilho.
 */
export function overflowDropdownTabs(tabs = [], hiddenTabIds = []) {
    const firstId = tabs[0]?.id ?? null;

    return tabs.filter((tab) => tab.id !== firstId && hiddenTabIds.includes(tab.id));
}
