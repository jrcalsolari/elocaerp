<?php

use App\Enums\CommercialDocumentType;
use App\Enums\FinancialTitleType;
use App\Enums\FiscalDocumentType;

return [

    /*
    |--------------------------------------------------------------------------
    | Consulta estruturada de dados do ERP pela IA (QueryErpDataTool)
    |--------------------------------------------------------------------------
    |
    | Allowlist de tabelas tenant que a GIA pode consultar, com a permissão
    | exigida por tabela (string ou lista = basta uma). Tabelas fora desta
    | lista não podem ser lidas nem juntadas.
    |
    | `requires`: tabela-filha que só pode ser consultada junto da tabela-mãe
    | (a permissão vem do discriminador da mãe).
    |
    */

    'tables' => [
        // Parceiros
        'partners' => ['permission' => 'partners.clients.view'],
        'partner_contacts' => ['permission' => 'partners.clients.view'],
        'partner_addresses' => ['permission' => 'partners.clients.view'],
        'partner_roles' => ['permission' => 'partners.clients.view'],
        'partner_origins' => ['permission' => 'partners.clients.view'],
        'partner_classifications' => ['permission' => 'partners.clients.view'],
        'address_types' => ['permission' => 'partners.clients.view'],
        'contact_types' => ['permission' => 'partners.clients.view'],

        // Organização
        'branches' => ['permission' => 'branches.view'],
        'warehouses' => ['permission' => 'settings.warehouses.view'],

        // Produtos e estoque
        'product_categories' => ['permission' => 'products.view'],
        'products' => ['permission' => ['products.view', 'services.view']],
        'product_variants' => ['permission' => 'products.view'],
        'product_suppliers' => ['permission' => 'products.view'],
        'product_bom_items' => ['permission' => 'products.view'],
        'product_units' => ['permission' => 'products.view'],
        'ncms' => ['permission' => ['products.view', 'fiscal.ncms.view']],
        'assets' => ['permission' => 'products.equipments.view', 'branch_column' => 'branch_id', 'warehouse_column' => 'warehouse_id'],
        'asset_meters' => ['permission' => 'products.equipments.view'],
        'stock_balances' => ['permission' => 'stock.view', 'warehouse_column' => 'warehouse_id'],
        'stock_movements' => ['permission' => 'stock.view', 'branch_column' => 'branch_id', 'warehouse_column' => 'warehouse_id'],

        // Comercial
        'price_tables' => ['permission' => 'commercial.price_tables.view'],
        'price_table_items' => ['permission' => 'commercial.price_tables.view'],
        'sales_channels' => ['permission' => 'settings.sales_channels.view'],
        'commercial_documents' => ['discriminated' => true, 'branch_column' => 'branch_id', 'warehouse_column' => 'warehouse_id'],
        'commercial_document_items' => ['requires' => 'commercial_documents'],
        'commercial_document_parties' => ['requires' => 'commercial_documents'],
        'ticket_details' => ['requires' => 'commercial_documents'],
        'billing_cycles' => ['permission' => 'commercial.rentals.view'],

        // Operação
        'inspection_checklists' => ['permission' => 'operation.inspections.view'],
        'damages' => ['permission' => 'operation.inspections.view'],
        'substitutions' => ['permission' => 'commercial.rentals.view'],
        'maintenances' => ['permission' => 'products.equipments.view'],

        // Field service
        'field_activity_types' => ['permission' => 'field.activity_types.view'],
        'field_skills' => ['permission' => 'field.skills.view'],
        'field_technicians' => ['permission' => 'field.technicians.view'],
        'field_teams' => ['permission' => 'field.teams.view'],
        'field_visits' => ['permission' => 'field.visits.view'],
        'field_visit_status_events' => ['permission' => 'field.visits.view'],
        'field_pendings' => ['permission' => 'field.pendings.view'],
        'field_form_templates' => ['permission' => 'field.form_templates.view'],
        'field_form_submissions' => ['permission' => 'field.visits.view'],
        'field_recurrences' => ['permission' => 'field.recurrences.view'],
        'field_vehicle_checkouts' => ['permission' => 'field.vehicles.view'],
        'field_expenses' => ['permission' => 'field.expenses.view'],

        // Fiscal
        'fiscal_documents' => ['discriminated' => true, 'branch_column' => 'branch_id'],
        'fiscal_document_items' => ['requires' => 'fiscal_documents'],
        'fiscal_document_taxes' => ['requires' => 'fiscal_documents'],
        'fiscal_document_events' => ['requires' => 'fiscal_documents'],
        'tax_groups' => ['permission' => 'fiscal.tax_groups.view'],
        'service_activities' => ['permission' => 'fiscal.service_activities.view'],
        'operation_natures' => ['permission' => 'fiscal.operation_natures.view'],
        'fiscal_cfops' => ['permission' => 'fiscal.documents.view'],
        'fiscal_municipalities' => ['permission' => 'fiscal.documents.view'],
        'contract_templates' => ['permission' => 'fiscal.contract_templates.view'],

        // Financeiro
        'chart_of_accounts' => ['permission' => 'settings.chart_of_accounts.view'],
        'cost_centers' => ['permission' => 'settings.cost_centers.view'],
        'financial_accounts' => ['permission' => 'settings.financial_accounts.view'],
        'payment_methods' => ['permission' => 'settings.payment_methods.view'],
        'financial_titles' => ['discriminated' => true],
        'financial_settlements' => ['permission' => 'financial.settlements.view'],
        'financial_settlement_reversals' => ['permission' => 'financial.settlements.view'],
        'cash_flow_entries' => ['permission' => 'financial.cash_flow.view'],

        // Transversal
        'status_definitions' => ['permission' => null],
        'custom_field_definitions' => ['permission' => 'settings.custom_fields.view'],
        'custom_field_values' => ['permission' => 'settings.custom_fields.view'],
    ],

    /*
    |--------------------------------------------------------------------------
    | Tabelas discriminadas por `type`
    |--------------------------------------------------------------------------
    |
    | Nelas o filtro `type` (= ou in) é obrigatório e cada valor exige a
    | permissão da tela correspondente.
    |
    */

    'discriminators' => [
        'commercial_documents' => [
            'column' => 'type',
            'enum' => CommercialDocumentType::class,
            'permissions' => [
                'negotiation' => 'commercial.negotiations.view',
                'proposal' => 'commercial.proposals.view',
                'quotation' => 'commercial.quotations.view',
                'rental' => 'commercial.rentals.view',
                'sale' => 'commercial.sales.view',
                'sale_return' => ['operation.returns.view', 'commercial.sales.view'],
                'purchase_order' => 'operation.purchases.view',
                'purchase_quote' => 'operation.purchase_quotes.view',
                'service_order' => 'operation.service_orders.view',
                'ticket' => 'tickets.view',
                'reservation' => 'operation.commitments.view',
                'shipment' => 'operation.shipments.view',
                'rental_return' => 'operation.rental_returns.view',
                'inspection' => 'operation.inspections.view',
            ],
        ],
        'financial_titles' => [
            'column' => 'type',
            'enum' => FinancialTitleType::class,
            'permissions' => [
                'receivable' => ['financial.receivables.view', 'financial.titles.view'],
                'payable' => ['financial.payables.view', 'financial.titles.view'],
            ],
        ],
        'fiscal_documents' => [
            'column' => 'type',
            'enum' => FiscalDocumentType::class,
            'permissions' => [
                'nfe' => 'fiscal.documents.view',
                'nfse' => 'fiscal.documents.view',
                'nfce' => 'fiscal.documents.view',
                'nf_purchase' => 'fiscal.documents.view',
                'rental_invoice' => ['fiscal.documents.view', 'fiscal.billing.view'],
            ],
        ],
    ],

    /*
    | Colunas nunca expostas (padrões fnmatch, aplicados a qualquer tabela).
    */
    'denied_columns' => [
        'password',
        '*password*',
        '*token*',
        '*secret*',
        '*certificate*',
        'api_key*',
        '*_pin',
        'pin',
        'csc',
        'csc_id',
        'customer_signature',
    ],

    'limits' => [
        'max_rows' => (int) env('AI_DATA_QUERY_MAX_ROWS', 200),
        'default_rows' => 50,
        'max_joins' => 4,
        'max_group_by' => 4,
        'max_aggregates' => 6,
        'max_filters' => 12,
        'statement_timeout_ms' => (int) env('AI_DATA_QUERY_TIMEOUT_MS', 5000),
    ],

];
