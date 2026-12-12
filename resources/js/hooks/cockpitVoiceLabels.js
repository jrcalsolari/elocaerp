const TOOL_LABELS = {
    get_current_context: 'Verificando contexto',
    resolve_relative_date: 'Calculando período',
    get_tenant_settings: 'Consultando configurações',
    get_today_agenda: 'Consultando agenda',
    get_cockpit_tab_metrics: 'Consultando indicadores',
    get_cockpit_drilldown: 'Detalhando indicador',
    get_erp_schema: 'Consultando schema',
    get_financial_summary: 'Consultando financeiro',
    query_financial_titles: 'Listando títulos',
    query_commercial_documents: 'Listando documentos',
    get_commercial_pipeline: 'Consultando pipeline',
    get_sales_summary: 'Consultando vendas',
    get_rentals_summary: 'Consultando locações',
    get_service_order_summary: 'Consultando ordens de serviço',
    get_operation_summary: 'Consultando operação',
    get_stock_summary: 'Consultando estoque',
    get_ticket_stats: 'Consultando chamados',
    get_billing_summary: 'Consultando faturamento',
    lookup_partners: 'Buscando parceiros',
    get_partner_insights: 'Consultando parceiro',
    list_reports: 'Listando relatórios',
    run_report: 'Executando relatório',
    delegate_to_screen_agent: 'Acionando o assistente da tela',
    list_screen_agents: 'Escolhendo o assistente certo',
    query_business_data: 'Consultando dados do ERP',
    query_erp_data: 'Consultando dados do ERP',
    export_erp_data: 'Gerando planilha',
    open_erp_screen: 'Abrindo a tela',
    search_erp_knowledge: 'Consultando a ajuda do ERP',
    read_uploaded_file: 'Lendo o arquivo',
    import_uploaded_file: 'Preparando importação',
};

const THINKING_PHRASES = [
    'Analisando seu pedido',
    'Consultando ferramentas',
    'Buscando informações',
    'Processando dados',
    'Montando resposta',
];

export function toolLabel(toolName) {
    if (!toolName) {
        return THINKING_PHRASES[0];
    }

    const normalized = toolName.replace(/Tool$/, '').replace(/([A-Z])/g, '_$1').toLowerCase().replace(/^_/, '');

    return TOOL_LABELS[normalized] ?? TOOL_LABELS[toolName] ?? `Consultando ${toolName}`;
}

export { THINKING_PHRASES };
