<?php

namespace App\Reports\Support;

use App\Reports\ReportDefinition;
use App\Support\CustomField\EntityCustomFieldColumns;
use App\Support\Export\PartnerListExportColumns;
use App\Support\Tql\AssetTqlFields;
use App\Support\Tql\BillingCycleTqlFields;
use App\Support\Tql\CommercialDocumentTqlFields;
use App\Support\Tql\FieldExpenseTqlFields;
use App\Support\Tql\FieldFormSubmissionTqlFields;
use App\Support\Tql\FieldPendingTqlFields;
use App\Support\Tql\FieldVisitTqlFields;
use App\Support\Tql\FiscalDocumentTqlFields;
use App\Support\Tql\InspectionTqlFields;
use App\Support\Tql\PartnerTqlFields;
use App\Support\Tql\ProductTqlFields;
use App\Support\Tql\StockBalanceTqlFields;
use Illuminate\Support\Facades\Schema;

/**
 * Fonte única de colunas de relatório alinhada a export/TQL das listagens.
 */
final class ReportColumnRegistry
{
    /**
     * @return array<int, array{key: string, label: string, default?: bool}>
     */
    public static function columnsFor(ReportDefinition $definition): array
    {
        $composed = ReportColumnComposer::catalogFor($definition);
        if ($composed !== []) {
            return self::appendCustomFields($definition, $composed);
        }

        if ($definition->engine === 'operational_shipment') {
            return ReportColumnComposer::shipmentColumns();
        }

        $static = match ($definition->engine) {
            'partner' => self::partnerColumns($definition),
            'product' => self::productColumns($definition),
            'asset' => self::assetColumns(),
            'commercial_document' => self::commercialDocumentColumns($definition),
            'financial' => self::financialColumns($definition),
            'inspection' => self::inspectionColumns(),
            'operational_return' => self::operationalReturnColumns(),
            'billing_cycle' => self::billingCycleColumns(),
            'bank_slip' => self::bankSlipColumns(),
            'stock' => self::stockColumns($definition),
            'fiscal' => self::fiscalColumns(),
            'abc' => self::abcColumns($definition),
            'commission' => self::commissionColumns($definition),
            'ranking' => self::rankingColumns(),
            'activity' => self::activityColumns(),
            'equipment' => self::equipmentColumns(),
            'status_time', 'ticket_stage_time', 'field_visit_status_time' => self::statusTimeColumns(),
            'field_visit' => self::fieldVisitColumns(),
            'field_visit_km' => self::fieldVisitKmColumns(),
            'field_pending' => self::fieldPendingColumns(),
            'field_expense' => self::fieldExpenseColumns(),
            'field_form_submission' => self::fieldFormSubmissionColumns(),
            'sale_reservation' => self::saleReservationColumns(),
            default => [],
        };

        if ($static === []) {
            return [];
        }

        return self::appendCustomFields($definition, $static);
    }

    /**
     * @return array<int, string>
     */
    public static function minimumKeysForEngine(string $engine): array
    {
        return match ($engine) {
            'partner' => array_column(PartnerListExportColumns::definitions(), 'key'),
            'commercial_document' => [
                'branch', 'number', 'customer', 'issue_date', 'status', 'total', 'channel',
            ],
            'financial' => [
                'branch', 'partner', 'document_number', 'due_date', 'status', 'amount',
            ],
            'commercial_line' => ['branch', 'document_number', 'customer', 'product', 'total'],
            default => [],
        };
    }

    /**
     * @param  array<int, array{key: string, label: string, default?: bool}>  $columns
     * @return array<int, array{key: string, label: string, default?: bool}>
     */
    private static function appendCustomFields(ReportDefinition $definition, array $columns): array
    {
        $context = ReportEntityContext::forDefinition($definition);
        if ($context['entity'] === null || ! Schema::hasTable('custom_field_definitions')) {
            return $columns;
        }

        return app(EntityCustomFieldColumns::class)->appendColumnDefinitions(
            $columns,
            $context['entity'],
            $context['scope'],
        );
    }

    /**
     * @return array<int, array{key: string, label: string, default?: bool}>
     */
    private static function partnerColumns(ReportDefinition $definition): array
    {
        $labels = PartnerTqlFields::labels();
        $exportKeys = array_column(PartnerListExportColumns::definitions(), 'key');

        $columns = [];
        foreach ($exportKeys as $key) {
            $columns[] = [
                'key' => $key,
                'label' => ReportColumnLabels::resolve($key, $labels),
                'default' => in_array($key, ['name', 'document', 'phone', 'email', 'status'], true),
            ];
        }

        if ($definition->option('preset') === 'aniversariantes') {
            foreach ($columns as &$column) {
                $column['default'] = in_array($column['key'], ['name', 'birth_date', 'phone', 'email'], true);
            }
        }

        return $columns;
    }

    /**
     * @return array<int, array{key: string, label: string, default?: bool}>
     */
    private static function productColumns(ReportDefinition $definition): array
    {
        $labels = ProductTqlFields::labels();
        $defaults = ['sku', 'name', 'sale_price', 'status'];
        $extra = [
            'sku' => 'Cód. interno',
            'gtin' => 'Código de barras',
            'cest' => 'CEST',
            'ncm' => 'NCM',
            'category' => 'Grupo',
            'stock' => 'Estoque',
            'is_service' => 'Serviço',
        ];

        $keys = array_values(array_unique(array_merge(array_keys($labels), array_keys($extra))));

        return array_map(fn (string $key) => [
            'key' => $key,
            'label' => ReportColumnLabels::resolve($key, array_merge($labels, $extra)),
            'default' => in_array($key, $defaults, true),
        ], $keys);
    }

    /**
     * @return array<int, array{key: string, label: string, default?: bool}>
     */
    private static function commercialDocumentColumns(ReportDefinition $definition): array
    {
        $preset = (string) $definition->option('preset', 'vendas');
        $labels = CommercialDocumentTqlFields::labels();

        $computed = [
            'customer' => 'Cliente',
            'seller' => 'Vendedor',
            'issue_time' => 'Horário',
            'due_at' => 'Previsão entrega',
            'cost' => 'Valor custo',
            'channel' => 'Canal',
            'product' => 'Produto',
            'quantity' => 'Quantidade',
            'equipments' => 'Equipamentos',
            'maintenance_type' => 'Tipo de O.S.',
            'field_activity_type' => 'Tipo de atividade (campo)',
            'service_location' => 'Local de atendimento',
            'visit_count' => 'Visitas',
            'open_visits' => 'Visitas abertas',
            'next_scheduled_at' => 'Próximo agendamento',
            'last_visit_status' => 'Última visita (situação)',
        ];

        $presetDefaults = match ($preset) {
            'os' => ['branch', 'number', 'customer', 'maintenance_type', 'issue_date', 'due_at', 'equipments', 'status', 'cost', 'total'],
            'vendas' => ['branch', 'number', 'customer', 'seller', 'issue_date', 'status', 'total', 'channel'],
            'chamados' => ['branch', 'number', 'customer', 'issue_date', 'status'],
            'orcamentos', 'locacoes', 'cotacoes', 'compras', 'assinaturas', 'contratos_servico', 'propostas', 'negociacoes' => [
                'branch', 'number', 'customer', 'issue_date', 'status', 'total',
            ],
            default => ['branch', 'number', 'customer', 'issue_date', 'status', 'total'],
        };

        $keys = array_values(array_unique(array_merge(array_keys($labels), array_keys($computed))));

        return array_map(fn (string $key) => [
            'key' => $key,
            'label' => ReportColumnLabels::resolve($key, array_merge($labels, $computed)),
            'default' => in_array($key, $presetDefaults, true),
        ], $keys);
    }

    /**
     * @return array<int, array{key: string, label: string, default?: bool}>
     */
    private static function financialColumns(ReportDefinition $definition): array
    {
        $preset = (string) $definition->option('preset', '');

        return match ($preset) {
            'extrato' => self::labeledColumns(
                [
                    'code', 'partner', 'document', 'description', 'chart_of_account', 'payment_method',
                    'financial_account', 'entry_date', 'due_date', 'competence_date', 'cost_center',
                    'status', 'amount_in', 'amount_out', 'amount', 'branch',
                ],
                ['code', 'partner', 'description', 'entry_date', 'status', 'amount'],
                ReportColumnLabels::catalog(),
            ),
            'baixas' => self::labeledColumns(
                ['settled_at', 'title', 'partner', 'type', 'financial_account', 'payment_method', 'amount', 'notes'],
                ['settled_at', 'title', 'partner', 'type', 'amount'],
                ReportColumnLabels::catalog(),
            ),
            'centro_custos' => self::labeledColumns(
                ['cost_center', 'entries', 'exits', 'balance'],
                ['cost_center', 'entries', 'exits', 'balance'],
                ReportColumnLabels::catalog(),
            ),
            'plano_contas' => self::labeledColumns(
                ['chart_of_account', 'entries', 'exits', 'balance'],
                ['chart_of_account', 'entries', 'exits', 'balance'],
                ReportColumnLabels::catalog(),
            ),
            'contas_bancarias' => self::labeledColumns(
                ['account', 'entries', 'exits', 'balance'],
                ['account', 'entries', 'exits', 'balance'],
                ReportColumnLabels::catalog(),
            ),
            default => ReportColumnComposer::financialTitleColumns(),
        };
    }

    /**
     * @param  list<string>  $keys
     * @param  list<string>  $defaults
     * @return array<int, array{key: string, label: string, default?: bool}>
     */
    private static function labeledColumns(array $keys, array $defaults, array $labels = []): array
    {
        return array_map(fn (string $key) => [
            'key' => $key,
            'label' => ReportColumnLabels::resolve($key, $labels),
            'default' => in_array($key, $defaults, true),
        ], $keys);
    }

    /**
     * @return array<int, array{key: string, label: string, default?: bool}>
     */
    private static function assetColumns(): array
    {
        $labels = AssetTqlFields::labels();

        return [
            ['key' => 'product', 'label' => 'Equipamento', 'default' => true],
            ['key' => 'product_sku', 'label' => 'Código produto'],
            ['key' => 'category', 'label' => 'Categoria'],
            ['key' => 'serial_number', 'label' => $labels['serial_number'], 'default' => true],
            ['key' => 'asset_tag', 'label' => $labels['asset_tag'], 'default' => true],
            ['key' => 'manufacturer', 'label' => 'Fabricante'],
            ['key' => 'model', 'label' => 'Modelo'],
            ['key' => 'status', 'label' => $labels['status'], 'default' => true],
            ['key' => 'branch', 'label' => $labels['branch'], 'default' => true],
            ['key' => 'warehouse', 'label' => $labels['warehouse']],
            ['key' => 'created_at', 'label' => $labels['created_at']],
        ];
    }

    /**
     * @return array<int, array{key: string, label: string, default?: bool}>
     */
    private static function inspectionColumns(): array
    {
        return self::labeledColumns(
            ['inspected_at', 'rental_number', 'asset', 'status', 'inspector', 'notes'],
            ['inspected_at', 'rental_number', 'asset', 'status', 'inspector'],
            InspectionTqlFields::labels(),
        );
    }

    /**
     * @return array<int, array{key: string, label: string, default?: bool}>
     */
    private static function operationalReturnColumns(): array
    {
        return self::labeledColumns(
            ['branch', 'rental_number', 'customer', 'return_date', 'status', 'products', 'notes'],
            ['branch', 'rental_number', 'customer', 'return_date', 'status', 'products'],
            ReportColumnLabels::catalog(),
        );
    }

    /**
     * @return array<int, array{key: string, label: string, default?: bool}>
     */
    private static function billingCycleColumns(): array
    {
        return self::labeledColumns(
            ['rental_number', 'cycle_number', 'period_start', 'period_end', 'due_date', 'amount', 'status'],
            ['rental_number', 'cycle_number', 'period_start', 'period_end', 'due_date', 'amount', 'status'],
            BillingCycleTqlFields::labels(),
        );
    }

    /**
     * @return array<int, array{key: string, label: string, default?: bool}>
     */
    private static function bankSlipColumns(): array
    {
        return self::labeledColumns(
            ['our_number', 'document_number', 'title', 'partner', 'due_date', 'amount', 'status', 'financial_account'],
            ['our_number', 'title', 'partner', 'due_date', 'amount', 'status'],
            ReportColumnLabels::catalog(),
        );
    }

    /**
     * @return array<int, array{key: string, label: string, default?: bool}>
     */
    private static function stockColumns(ReportDefinition $definition): array
    {
        $preset = (string) $definition->option('preset', 'saldo');

        if (in_array($preset, ['movimentacoes', 'transferencias'], true)) {
            return self::labeledColumns(
                ['date', 'branch', 'warehouse', 'destination_warehouse', 'sku', 'product', 'type', 'quantity', 'balance_after', 'notes'],
                ['date', 'branch', 'warehouse', 'sku', 'product', 'type', 'quantity'],
                ReportColumnLabels::catalog(),
            );
        }

        if ($preset === 'inventario') {
            return self::labeledColumns(
                ['branch', 'warehouse', 'sku', 'product', 'quantity', 'as_of'],
                ['branch', 'warehouse', 'sku', 'product', 'quantity', 'as_of'],
                ReportColumnLabels::catalog(),
            );
        }

        $labels = array_merge(StockBalanceTqlFields::labels(), [
            'shortage' => 'Faltante',
            'available' => 'Disponível',
            'category' => 'Categoria',
            'status' => 'Status',
            'branch' => 'Filial',
            'sku' => 'SKU',
            'product' => 'Produto',
        ]);

        return self::labeledColumns(
            ['branch', 'warehouse', 'sku', 'product', 'category', 'quantity', 'reserved', 'shortage', 'available', 'status'],
            ['branch', 'warehouse', 'sku', 'product', 'quantity', 'available'],
            $labels,
        );
    }

    /**
     * @return array<int, array{key: string, label: string, default?: bool}>
     */
    private static function saleReservationColumns(): array
    {
        $labels = array_merge(ReportColumnLabels::catalog(), [
            'document_number' => 'Pedido',
            'reserved' => 'Reservado',
            'shortage' => 'Faltante',
            'quantity' => 'Quantidade',
        ]);

        return self::labeledColumns(
            ['branch', 'warehouse', 'sku', 'product', 'document_number', 'customer', 'quantity', 'reserved', 'shortage'],
            ['branch', 'warehouse', 'product', 'document_number', 'reserved', 'shortage'],
            $labels,
        );
    }

    /**
     * @return array<int, array{key: string, label: string, default?: bool}>
     */
    private static function fiscalColumns(): array
    {
        return self::labeledColumns(
            ['number', 'access_key', 'type', 'status', 'partner', 'branch', 'issue_date', 'subtotal', 'tax_total', 'total', 'created_at'],
            ['number', 'access_key', 'status', 'partner', 'issue_date', 'total'],
            FiscalDocumentTqlFields::labels(),
        );
    }

    /**
     * @return array<int, array{key: string, label: string, default?: bool}>
     */
    private static function abcColumns(ReportDefinition $definition): array
    {
        $preset = (string) $definition->option('preset', 'abc_produtos');

        if ($preset === 'abc_clientes') {
            return self::labeledColumns(
                ['rank', 'customer', 'document', 'total_value', 'percent', 'accumulated_percent', 'abc_class'],
                ['rank', 'customer', 'total_value', 'percent', 'accumulated_percent', 'abc_class'],
                ReportColumnLabels::catalog(),
            );
        }

        if ($preset === 'abc_estoque') {
            return self::labeledColumns(
                ['rank', 'product', 'sku', 'quantity', 'total_value', 'percent', 'accumulated_percent', 'abc_class'],
                ['rank', 'product', 'sku', 'total_value', 'percent', 'accumulated_percent', 'abc_class'],
                ReportColumnLabels::catalog(),
            );
        }

        return self::labeledColumns(
            ['rank', 'product', 'sku', 'total_value', 'percent', 'accumulated_percent', 'abc_class'],
            ['rank', 'product', 'total_value', 'percent', 'accumulated_percent', 'abc_class'],
            ReportColumnLabels::catalog(),
        );
    }

    /**
     * @return array<int, array{key: string, label: string, default?: bool}>
     */
    private static function commissionColumns(ReportDefinition $definition): array
    {
        $preset = (string) $definition->option('preset', 'comissao_venda');

        if (in_array($preset, ['comissao_produto', 'comissao_servico'], true)) {
            return self::labeledColumns(
                ['branch', 'document_number', 'seller', 'product', 'total', 'commission_percent', 'commission_value'],
                ['branch', 'document_number', 'product', 'total', 'commission_value'],
                ReportColumnLabels::catalog(),
            );
        }

        return self::labeledColumns(
            ['branch', 'number', 'seller', 'customer', 'issue_date', 'total', 'commission_percent', 'commission_value', 'status'],
            ['branch', 'number', 'seller', 'customer', 'issue_date', 'total', 'commission_value'],
            ReportColumnLabels::catalog(),
        );
    }

    /**
     * @return array<int, array{key: string, label: string, default?: bool}>
     */
    private static function rankingColumns(): array
    {
        return self::labeledColumns(
            ['rank', 'customer', 'document', 'orders_count', 'total_value', 'quantity'],
            ['rank', 'customer', 'orders_count', 'total_value'],
            ReportColumnLabels::catalog(),
        );
    }

    /**
     * @return array<int, array{key: string, label: string, default?: bool}>
     */
    private static function activityColumns(): array
    {
        return self::labeledColumns(
            ['occurred_at', 'user', 'event', 'subject', 'description'],
            ['occurred_at', 'user', 'event', 'subject', 'description'],
            ReportColumnLabels::catalog(),
        );
    }

    /**
     * @return array<int, array{key: string, label: string, default?: bool}>
     */
    private static function equipmentColumns(): array
    {
        return self::labeledColumns(
            ['branch', 'document_number', 'customer', 'equipment', 'brand', 'model', 'serial', 'maintenance_type', 'issue_date', 'status'],
            ['branch', 'document_number', 'customer', 'equipment', 'issue_date', 'status'],
            ReportColumnLabels::catalog(),
        );
    }

    /**
     * @return array<int, array{key: string, label: string, default?: bool}>
     */
    private static function statusTimeColumns(): array
    {
        return self::labeledColumns(
            ['document_number', 'customer', 'status', 'entered_at', 'exited_at', 'duration'],
            ['document_number', 'customer', 'status', 'entered_at', 'duration'],
            ReportColumnLabels::catalog(),
        );
    }

    /**
     * @return array<int, array{key: string, label: string, default?: bool}>
     */
    private static function fieldVisitColumns(): array
    {
        return self::labeledColumns(
            [
                'branch', 'customer', 'service_address', 'scheduled_at', 'signed_at',
                'service_order', 'sequence', 'status', 'technician', 'secondary_technicians',
                'activity_type', 'sla_dispatch_due_at', 'sla_on_site_due_at', 'sla_dispatch_ok',
                'sla_on_site_ok', 'impediment_notes', 'delivery_received_at', 'delivery_viewed_at',
                'has_signature', 'return_of_sequence', 'traveled_km',
            ],
            ['branch', 'customer', 'scheduled_at', 'service_order', 'sequence', 'status', 'technician'],
            array_merge(FieldVisitTqlFields::labels(), [
                'branch' => 'Filial',
                'customer' => 'Cliente',
                'service_address' => 'Endereço',
                'secondary_technicians' => 'Auxiliares',
                'sla_dispatch_ok' => 'SLA despacho OK',
                'sla_on_site_ok' => 'SLA no local OK',
                'impediment_notes' => 'Impedimento',
                'delivery_received_at' => 'Recebida no app',
                'delivery_viewed_at' => 'Visualizada no app',
                'has_signature' => 'Assinatura',
                'return_of_sequence' => 'Retorno da visita #',
                'signed_at' => 'Assinado em',
                'traveled_km' => 'Km rodado',
            ]),
        );
    }

    /**
     * @return array<int, array{key: string, label: string, default?: bool}>
     */
    private static function fieldVisitKmColumns(): array
    {
        return self::labeledColumns(
            ['technician', 'customer', 'service_order', 'sequence', 'scheduled_at', 'status', 'traveled_km'],
            ['technician', 'service_order', 'scheduled_at', 'traveled_km'],
            [
                'traveled_km' => 'Km rodado',
            ],
        );
    }

    /**
     * @return array<int, array{key: string, label: string, default?: bool}>
     */
    private static function fieldPendingColumns(): array
    {
        return self::labeledColumns(
            ['service_order', 'visit_sequence', 'title', 'status', 'due_at', 'resolved_at', 'visible_to_customer', 'asset'],
            ['service_order', 'title', 'status', 'due_at'],
            array_merge(FieldPendingTqlFields::labels(), [
                'service_order' => 'O.S.',
                'visit_sequence' => 'Visita #',
                'visible_to_customer' => 'Visível ao cliente',
                'asset' => 'Equipamento',
                'resolved_at' => 'Resolvido em',
            ]),
        );
    }

    /**
     * @return array<int, array{key: string, label: string, default?: bool}>
     */
    private static function fieldExpenseColumns(): array
    {
        return self::labeledColumns(
            [
                'expense_date', 'technician', 'visit_sequence', 'service_order', 'amount', 'status',
                'description', 'allocated_service_order', 'allocated_amount', 'share_percent',
            ],
            ['expense_date', 'technician', 'service_order', 'amount', 'status'],
            array_merge(FieldExpenseTqlFields::labels(), [
                'expense_date' => 'Data',
                'technician' => 'Colaborador',
                'visit_sequence' => 'Visita #',
                'service_order' => 'O.S. (despesa)',
                'allocated_service_order' => 'O.S. (rateio)',
                'allocated_amount' => 'Valor rateado',
                'share_percent' => '% rateio',
            ]),
        );
    }

    /**
     * @return array<int, array{key: string, label: string, default?: bool}>
     */
    private static function fieldFormSubmissionColumns(): array
    {
        return self::labeledColumns(
            ['template', 'visit_sequence', 'service_order', 'context', 'submitted_at', 'answers_summary'],
            ['template', 'visit_sequence', 'service_order', 'submitted_at'],
            array_merge(FieldFormSubmissionTqlFields::labels(), [
                'template' => 'Formulário',
                'visit_sequence' => 'Visita #',
                'service_order' => 'O.S.',
                'submitted_at' => 'Preenchido em',
                'answers_summary' => 'Respostas (resumo)',
            ]),
        );
    }
}
