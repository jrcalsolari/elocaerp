<?php

namespace App\Ai\Support;

class CockpitActionRegistry
{
    /**
     * @return array<int, array{name: string, label: string, kind: string, enabled: bool}>
     */
    public function all(): array
    {
        return array_merge($this->queryTools(), $this->mutateTools());
    }

    /**
     * @return array<int, array{name: string, label: string, kind: string, enabled: bool}>
     */
    public function queryTools(): array
    {
        return [
            ['name' => 'get_current_context', 'label' => 'Contexto atual (data, usuário, tenant)', 'kind' => 'query', 'enabled' => true],
            ['name' => 'resolve_relative_date', 'label' => 'Resolver período relativo', 'kind' => 'query', 'enabled' => true],
            ['name' => 'get_tenant_settings', 'label' => 'Configurações do tenant', 'kind' => 'query', 'enabled' => true],
            ['name' => 'get_today_agenda', 'label' => 'Agenda do dia', 'kind' => 'query', 'enabled' => true],
            ['name' => 'get_cockpit_tab_metrics', 'label' => 'Métricas do Cockpit por aba', 'kind' => 'query', 'enabled' => true],
            ['name' => 'get_cockpit_drilldown', 'label' => 'Detalhe de indicador do Cockpit', 'kind' => 'query', 'enabled' => true],
            ['name' => 'get_erp_schema', 'label' => 'Schema do banco por domínio', 'kind' => 'query', 'enabled' => true],
            ['name' => 'get_financial_summary', 'label' => 'Resumo financeiro CR/CP', 'kind' => 'query', 'enabled' => true],
            ['name' => 'query_financial_titles', 'label' => 'Consultar títulos financeiros', 'kind' => 'query', 'enabled' => true],
            ['name' => 'query_commercial_documents', 'label' => 'Consultar documentos comerciais', 'kind' => 'query', 'enabled' => true],
            ['name' => 'get_sales_summary', 'label' => 'Resumo de vendas', 'kind' => 'query', 'enabled' => true],
            ['name' => 'get_rentals_summary', 'label' => 'Resumo de locações', 'kind' => 'query', 'enabled' => true],
            ['name' => 'get_service_order_summary', 'label' => 'Resumo de ordens de serviço', 'kind' => 'query', 'enabled' => true],
            ['name' => 'get_operation_summary', 'label' => 'Resumo operacional', 'kind' => 'query', 'enabled' => true],
            ['name' => 'get_stock_summary', 'label' => 'Resumo de estoque', 'kind' => 'query', 'enabled' => true],
            ['name' => 'get_ticket_stats', 'label' => 'Estatísticas de chamados', 'kind' => 'query', 'enabled' => true],
            ['name' => 'get_billing_summary', 'label' => 'Resumo de faturamento', 'kind' => 'query', 'enabled' => true],
            ['name' => 'lookup_partners', 'label' => 'Buscar parceiros', 'kind' => 'query', 'enabled' => true],
            ['name' => 'get_partner_insights', 'label' => 'Insights de parceiro', 'kind' => 'query', 'enabled' => true],
            ['name' => 'list_reports', 'label' => 'Listar relatórios', 'kind' => 'query', 'enabled' => true],
            ['name' => 'run_report', 'label' => 'Executar relatório', 'kind' => 'query', 'enabled' => true],
        ];
    }

    /**
     * @return array<int, array{name: string, label: string, kind: string, enabled: bool}>
     */
    public function mutateTools(): array
    {
        return [
            ['name' => 'settle_receivable', 'label' => 'Confirmar recebimento', 'kind' => 'mutate', 'enabled' => false],
            ['name' => 'create_quotation', 'label' => 'Criar orçamento', 'kind' => 'mutate', 'enabled' => false],
            ['name' => 'open_ticket', 'label' => 'Abrir chamado', 'kind' => 'mutate', 'enabled' => false],
            ['name' => 'create_shipment', 'label' => 'Criar envio', 'kind' => 'mutate', 'enabled' => false],
        ];
    }
}
