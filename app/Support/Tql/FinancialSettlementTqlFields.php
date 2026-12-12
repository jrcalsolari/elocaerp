<?php

namespace App\Support\Tql;

class FinancialSettlementTqlFields
{
    public static function definitions(): array
    {
        return [
            'title' => ['column' => 'financial_title_id', 'kind' => 'relation'],
            'financial_account' => ['column' => 'financial_account_id', 'kind' => 'relation'],
            'payment_method' => ['column' => 'payment_method_id', 'kind' => 'relation'],
            'amount' => ['column' => 'amount', 'kind' => 'number'],
            'settled_at' => ['column' => 'settled_at', 'kind' => 'date'],
            'notes' => ['column' => 'notes', 'kind' => 'text'],
            'created_at' => ['column' => 'created_at', 'kind' => 'date'],
        ];
    }

    public static function labels(): array
    {
        return [
            'title' => 'Título',
            'financial_account' => 'Conta financeira',
            'payment_method' => 'Forma de pagamento',
            'amount' => 'Valor',
            'settled_at' => 'Data',
            'notes' => 'Observações',
            'created_at' => 'Cadastrado em',
        ];
    }
}
