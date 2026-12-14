<?php

namespace App\Support\Tql;

use App\Enums\PaymentMethodType;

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
        return array_map(
            fn (PaymentMethodType $type) => ['id' => $type->value, 'name' => $type->label()],
            PaymentMethodType::cases(),
        );
    }

    public static function typeLabel(?string $value): string
    {
        return TqlSelectValues::label(self::typeValues(), $value);
    }
}
