<?php

namespace App\Support\Tql;

class ChartOfAccountTqlFields
{
    /**
     * @return array<string, array{column: string, kind: string, values?: list<array{id: string, name: string}>}>
     */
    public static function definitions(): array
    {
        return [
            'code' => ['column' => 'code', 'kind' => 'text'],
            'name' => ['column' => 'name', 'kind' => 'text'],
            'type' => [
                'column' => 'type',
                'kind' => 'select',
                'values' => self::typeValues(),
            ],
            'parent_id' => ['column' => 'parent_id', 'kind' => 'select'],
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
            'code' => 'Código',
            'name' => 'Nome',
            'type' => 'Tipo',
            'parent_id' => 'Conta pai',
            'active' => 'Ativo',
            'created_at' => 'Cadastrado em',
        ];
    }

    /**
     * @return list<array{id: string, name: string}>
     */
    public static function typeValues(): array
    {
        return [
            ['id' => 'asset', 'name' => 'Ativo'],
            ['id' => 'liability', 'name' => 'Passivo'],
            ['id' => 'equity', 'name' => 'Patrimônio líquido'],
            ['id' => 'revenue', 'name' => 'Receita'],
            ['id' => 'expense', 'name' => 'Despesa'],
        ];
    }

    public static function typeLabel(?string $value): string
    {
        return TqlSelectValues::label(self::typeValues(), $value);
    }
}
