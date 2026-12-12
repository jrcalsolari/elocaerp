<?php

namespace App\Support\Tql;

class PaymentMethodTqlFields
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

    /**
     * @return list<array{id: string, name: string}>
     */
    public static function typeValues(): array
    {
        return [
            ['id' => 'cash', 'name' => 'Dinheiro'],
            ['id' => 'pix', 'name' => 'PIX'],
            ['id' => 'card', 'name' => 'Cartão'],
            ['id' => 'bank_slip', 'name' => 'Boleto'],
            ['id' => 'transfer', 'name' => 'Transferência'],
        ];
    }

    public static function typeLabel(?string $value): string
    {
        return TqlSelectValues::label(self::typeValues(), $value);
    }
}
