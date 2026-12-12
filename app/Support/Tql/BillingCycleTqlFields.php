<?php

namespace App\Support\Tql;

use App\Enums\CommercialDocumentStatus;

class BillingCycleTqlFields
{
    public static function definitions(): array
    {
        return [
            'cycle_number' => ['column' => 'billing_cycles.cycle_number', 'kind' => 'number'],
            'document' => [
                'column' => 'billing_cycles.commercial_document_id',
                'kind' => 'relation',
                'relation' => 'document',
                'lookupEntity' => 'rentals',
            ],
            'document_number' => [
                'column' => 'number',
                'kind' => 'has_one_text',
                'relation' => 'document',
            ],
            'document_status' => [
                'column' => 'status',
                'kind' => 'has_one_select',
                'relation' => 'document',
                'values' => self::documentStatusValues(),
            ],
            'branch' => [
                'column' => 'branch_id',
                'kind' => 'has_one_select',
                'relation' => 'document',
                'lookupEntity' => 'branches',
            ],
            'sales_channel' => [
                'column' => 'sales_channel_id',
                'kind' => 'has_one_select',
                'relation' => 'document',
            ],
            'warehouse' => [
                'column' => 'warehouse_id',
                'kind' => 'has_one_select',
                'relation' => 'document',
                'lookupEntity' => 'warehouses',
            ],
            'document_issue_date' => [
                'column' => 'issue_date',
                'kind' => 'has_one_date',
                'relation' => 'document',
            ],
            'document_start_date' => [
                'column' => 'start_date',
                'kind' => 'has_one_date',
                'relation' => 'document',
            ],
            'document_end_date' => [
                'column' => 'end_date',
                'kind' => 'has_one_date',
                'relation' => 'document',
            ],
            'document_total' => [
                'column' => 'total',
                'kind' => 'has_one_number',
                'relation' => 'document',
            ],
            'customer' => [
                'column' => 'partner_id',
                'kind' => 'select',
                'lookupEntity' => 'partners',
            ],
            'period_start' => ['column' => 'billing_cycles.period_start', 'kind' => 'date'],
            'period_end' => ['column' => 'billing_cycles.period_end', 'kind' => 'date'],
            'due_date' => ['column' => 'billing_cycles.due_date', 'kind' => 'date'],
            'generate_date' => ['column' => 'generate_date', 'kind' => 'date'],
            'amount' => ['column' => 'billing_cycles.amount', 'kind' => 'number'],
            'status' => ['column' => 'billing_cycles.status', 'kind' => 'select'],
            'billable' => ['column' => 'billable', 'kind' => 'bool'],
            'has_title' => ['column' => 'has_title', 'kind' => 'bool'],
            'created_at' => ['column' => 'billing_cycles.created_at', 'kind' => 'date'],
            'updated_at' => ['column' => 'billing_cycles.updated_at', 'kind' => 'date'],
        ];
    }

    /**
     * @return array<int, array{id: string, name: string}>
     */
    public static function documentStatusValues(): array
    {
        return array_map(
            fn (CommercialDocumentStatus $status) => [
                'id' => $status->value,
                'name' => $status->label(),
            ],
            CommercialDocumentStatus::cases(),
        );
    }

    public static function labels(): array
    {
        return [
            'cycle_number' => 'Ciclo',
            'document' => 'Locação',
            'document_number' => 'Número da locação',
            'document_status' => 'Situação da locação',
            'branch' => 'Filial',
            'sales_channel' => 'Canal de venda',
            'warehouse' => 'Depósito',
            'document_issue_date' => 'Emissão da locação',
            'document_start_date' => 'Início da locação',
            'document_end_date' => 'Fim da locação',
            'document_total' => 'Total da locação',
            'customer' => 'Cliente',
            'period_start' => 'Início do período',
            'period_end' => 'Fim do período',
            'due_date' => 'Vencimento',
            'generate_date' => 'Gerar em',
            'amount' => 'Valor',
            'status' => 'Situação do ciclo',
            'billable' => 'Faturável',
            'has_title' => 'Tem título financeiro',
            'created_at' => 'Cadastrado em',
            'updated_at' => 'Atualizado em',
        ];
    }
}
