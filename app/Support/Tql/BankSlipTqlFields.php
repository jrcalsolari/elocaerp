<?php

namespace App\Support\Tql;

class BankSlipTqlFields
{
    /**
     * @return array<string, array<string, mixed>>
     */
    public static function definitions(): array
    {
        return [
            'status' => ['column' => 'status', 'kind' => 'select'],
            'our_number' => ['column' => 'our_number', 'kind' => 'text'],
            'document_number' => ['column' => 'document_number', 'kind' => 'text'],
            'is_current' => ['column' => 'is_current', 'kind' => 'bool'],
            'due_date' => ['column' => 'due_date', 'kind' => 'has_one_date', 'relation' => 'financialTitle'],
            'amount' => ['column' => 'amount', 'kind' => 'has_one_number', 'relation' => 'financialTitle'],
            'created_at' => ['column' => 'created_at', 'kind' => 'date'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function labels(): array
    {
        return [
            'status' => 'Situação',
            'our_number' => 'Nosso número',
            'document_number' => 'Número do documento',
            'is_current' => 'Boleto vigente',
            'due_date' => 'Vencimento do título',
            'amount' => 'Valor do título',
            'created_at' => 'Gerado em',
        ];
    }
}
