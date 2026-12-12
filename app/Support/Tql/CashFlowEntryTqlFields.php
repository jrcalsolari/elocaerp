<?php

namespace App\Support\Tql;

class CashFlowEntryTqlFields
{
    public static function definitions(): array
    {
        return [
            'description' => ['column' => 'description', 'kind' => 'text'],
            'type' => [
                'column' => 'type',
                'kind' => 'select',
                'values' => [
                    ['id' => 'in', 'name' => 'Entrada'],
                    ['id' => 'out', 'name' => 'Saída'],
                ],
            ],
            'amount' => ['column' => 'amount', 'kind' => 'number'],
            'entry_date' => ['column' => 'entry_date', 'kind' => 'date'],
            'created_at' => ['column' => 'created_at', 'kind' => 'date'],
        ];
    }

    public static function labels(): array
    {
        return [
            'description' => 'Descrição',
            'type' => 'Tipo',
            'amount' => 'Valor',
            'entry_date' => 'Data',
            'created_at' => 'Cadastrado em',
        ];
    }
}
