<?php

namespace App\Support\Tql;

class FinancialTitleTqlFields
{
    /**
     * @return array<string, array{column: string, kind: string, values?: array<int, array{id: string, name: string}>}>
     */
    public static function definitions(): array
    {
        return [
            'description' => ['column' => 'description', 'kind' => 'text'],
            'type' => [
                'column' => 'type',
                'kind' => 'select',
                'values' => [
                    ['id' => 'receivable', 'name' => 'A receber'],
                    ['id' => 'payable', 'name' => 'A pagar'],
                ],
            ],
            'status' => [
                'column' => 'status',
                'kind' => 'select',
                'values' => [
                    ['id' => 'open', 'name' => 'Em aberto'],
                    ['id' => 'partial', 'name' => 'Parcial'],
                    ['id' => 'overdue', 'name' => 'Atrasado'],
                    ['id' => 'paid', 'name' => 'Pago'],
                    ['id' => 'cancelled', 'name' => 'Cancelado'],
                ],
            ],
            'partner' => ['column' => 'partner_id', 'kind' => 'relation'],
            'commercial_document' => [
                'column' => 'number',
                'kind' => 'has_one_text',
                'relation' => 'commercialDocument',
            ],
            'chart_of_account' => [
                'column' => 'chart_of_account_id',
                'kind' => 'relation',
                'relation' => 'chartOfAccount',
            ],
            'payment_method' => [
                'column' => 'payment_method_id',
                'kind' => 'relation',
                'relation' => 'paymentMethod',
            ],
            'amount' => ['column' => 'amount', 'kind' => 'number'],
            'paid_amount' => ['column' => 'paid_amount', 'kind' => 'number'],
            'due_date' => ['column' => 'due_date', 'kind' => 'date'],
            'issue_date' => ['column' => 'issue_date', 'kind' => 'date'],
            'competence_date' => ['column' => 'competence_date', 'kind' => 'date'],
            'cost_center' => [
                'column' => 'cost_center_id',
                'kind' => 'relation',
                'relation' => 'costCenter',
                'lookupEntity' => 'costCenters',
            ],
            'notes' => ['column' => 'notes', 'kind' => 'text'],
            'branch' => [
                'column' => 'branch_id',
                'kind' => 'relation',
                'lookupEntity' => 'branches',
            ],
            'installment' => ['column' => 'installment', 'kind' => 'number'],
            'installments_total' => ['column' => 'installments_total', 'kind' => 'number'],
            'created_at' => ['column' => 'created_at', 'kind' => 'date'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function labels(): array
    {
        return [
            'description' => 'Descrição',
            'type' => 'Tipo',
            'status' => 'Situação',
            'partner' => 'Parceiro',
            'commercial_document' => 'Documento origem',
            'chart_of_account' => 'Plano de contas',
            'payment_method' => 'Forma de pagamento',
            'amount' => 'Valor',
            'paid_amount' => 'Valor pago',
            'due_date' => 'Vencimento',
            'issue_date' => 'Emissão',
            'competence_date' => 'Competência',
            'cost_center' => 'Centro de custo',
            'notes' => 'Observações',
            'branch' => 'Filial',
            'installment' => 'Parcela',
            'installments_total' => 'Total de parcelas',
            'created_at' => 'Cadastrado em',
        ];
    }
}
