export const cockpitTabs = [
    { id: 'geral', label: 'Geral', icon: 'gauge-high' },
    { id: 'comercial', label: 'Comercial', icon: 'handshake' },
    { id: 'vendas', label: 'Vendas', icon: 'cart-shopping' },
    { id: 'locacoes', label: 'Locações', icon: 'calendar-days' },
    { id: 'financeiro', label: 'Financeiro', icon: 'coins' },
    { id: 'os', label: 'Ordens de serviço', icon: 'screwdriver-wrench' },
    { id: 'campo', label: 'Campo', icon: 'location-crosshairs' },
    { id: 'operacao', label: 'Operação', icon: 'truck' },
    { id: 'estoque', label: 'Estoque', icon: 'warehouse' },
    { id: 'compras', label: 'Compras', icon: 'bag-shopping' },
    { id: 'fiscal', label: 'Fiscal', icon: 'file-invoice' },
    { id: 'atendimentos', label: 'Atendimentos', icon: 'headset' },
    { id: 'ia', label: 'Uso de IA', icon: 'wand-magic-sparkles' },
];

export function findCockpitTab(tabId) {
    return cockpitTabs.find((tab) => tab.id === tabId) ?? cockpitTabs[0];
}
