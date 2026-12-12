<?php

namespace App\Support\Tql;

class FinancialAccountTqlFields
{
    /**
     * @return array<string, array{column: string, kind: string, values?: list<array{id: string, name: string}>}>
     */
    public static function definitions(): array
    {
        return [
            'name' => ['column' => 'name', 'kind' => 'text'],
            'type' => [
                'column' => 'type',
                'kind' => 'select',
                'values' => self::typeValues(),
            ],
            'bank_code' => ['column' => 'bank_code', 'kind' => 'text'],
            'agency' => ['column' => 'agency', 'kind' => 'text'],
            'account_number' => ['column' => 'account_number', 'kind' => 'text'],
            'balance' => ['column' => 'balance', 'kind' => 'number'],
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
            'bank_code' => 'Código banco',
            'agency' => 'Agência',
            'account_number' => 'Conta',
            'balance' => 'Saldo',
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
            ['id' => 'bank', 'name' => 'Banco'],
            ['id' => 'cash', 'name' => 'Caixa'],
            ['id' => 'investment', 'name' => 'Investimento'],
        ];
    }

    public static function typeLabel(?string $value): string
    {
        return TqlSelectValues::label(self::typeValues(), $value);
    }
}
