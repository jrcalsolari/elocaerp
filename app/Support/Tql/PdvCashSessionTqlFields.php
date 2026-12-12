<?php

namespace App\Support\Tql;

class PdvCashSessionTqlFields
{
    public static function definitions(): array
    {
        return [
            'status' => ['column' => 'status', 'kind' => 'select'],
            'opening_balance' => ['column' => 'opening_balance', 'kind' => 'number'],
            'closing_balance' => ['column' => 'closing_balance', 'kind' => 'number'],
            'opened_at' => ['column' => 'opened_at', 'kind' => 'date'],
            'closed_at' => ['column' => 'closed_at', 'kind' => 'date'],
            'created_at' => ['column' => 'created_at', 'kind' => 'date'],
        ];
    }

    public static function labels(): array
    {
        return [
            'status' => 'Situação',
            'opening_balance' => 'Saldo abertura',
            'closing_balance' => 'Saldo fechamento',
            'opened_at' => 'Abertura',
            'closed_at' => 'Fechamento',
            'created_at' => 'Cadastrado em',
        ];
    }
}
