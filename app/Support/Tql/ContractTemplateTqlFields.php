<?php

namespace App\Support\Tql;

class ContractTemplateTqlFields
{
    /**
     * @return array<string, array{column: string, kind: string, values?: array<int, array{id: string, name: string}>}>
     */
    public static function definitions(): array
    {
        return [
            'name' => ['column' => 'name', 'kind' => 'text'],
            'type' => [
                'column' => 'type',
                'kind' => 'select',
                'values' => [
                    ['id' => 'rental', 'name' => 'Locação'],
                    ['id' => 'service', 'name' => 'Serviço'],
                ],
            ],
            'active' => ['column' => 'active', 'kind' => 'bool'],
            'created_at' => ['column' => 'created_at', 'kind' => 'date'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function labels(): array
    {
        return [
            'name' => 'Nome',
            'type' => 'Tipo',
            'active' => 'Ativo',
            'created_at' => 'Cadastrado em',
        ];
    }

    public static function typeLabel(?string $value): string
    {
        return TqlSelectValues::label(self::definitions()['type']['values'] ?? [], $value);
    }
}
