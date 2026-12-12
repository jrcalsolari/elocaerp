<?php

namespace App\Support\Tql;

use App\Enums\PriceTablePurpose;

class PriceTableTqlFields
{
    public static function definitions(): array
    {
        return [
            'name' => ['column' => 'name', 'kind' => 'text'],
            'purpose' => [
                'column' => 'purpose',
                'kind' => 'select',
                'values' => collect(PriceTablePurpose::cases())
                    ->map(fn (PriceTablePurpose $purpose) => ['id' => $purpose->value, 'name' => $purpose->label()])
                    ->all(),
            ],
            'currency' => ['column' => 'currency', 'kind' => 'text'],
            'active' => ['column' => 'active', 'kind' => 'bool'],
            'is_default' => ['column' => 'is_default', 'kind' => 'bool'],
            'valid_from' => ['column' => 'valid_from', 'kind' => 'date'],
            'valid_until' => ['column' => 'valid_until', 'kind' => 'date'],
            'created_at' => ['column' => 'created_at', 'kind' => 'date'],
        ];
    }

    public static function labels(): array
    {
        return [
            'name' => 'Nome',
            'purpose' => 'Tipo',
            'currency' => 'Moeda',
            'active' => 'Ativa',
            'is_default' => 'Padrão',
            'valid_from' => 'Válida de',
            'valid_until' => 'Válida até',
            'created_at' => 'Cadastrado em',
        ];
    }
}
