<?php

namespace App\Support\Tql;

use App\Enums\EntityType;
use App\Enums\FormRequiredScope;

class CustomFieldDefinitionTqlFields
{
    /**
     * @return array<string, array{column: string, kind: string, values?: array<int, array{id: string, name: string}>}>
     */
    public static function definitions(): array
    {
        return [
            'entity_type' => [
                'column' => 'entity_type',
                'kind' => 'select',
                'values' => collect(EntityType::cases())
                    ->map(fn (EntityType $type) => ['id' => $type->value, 'name' => $type->label()])
                    ->values()
                    ->all(),
            ],
            'scope' => [
                'column' => 'scope',
                'kind' => 'select',
                'values' => collect(array_merge(
                    FormRequiredScope::partnerOptions(),
                    FormRequiredScope::financialTitleOptions(),
                ))
                    ->unique('value')
                    ->map(fn (array $option) => ['id' => $option['value'], 'name' => $option['label']])
                    ->values()
                    ->all(),
            ],
            'key' => ['column' => 'key', 'kind' => 'text'],
            'label' => ['column' => 'label', 'kind' => 'text'],
            'type' => [
                'column' => 'type',
                'kind' => 'select',
                'values' => self::typeValues(),
            ],
            'group' => ['column' => 'group', 'kind' => 'text'],
            'sort_order' => ['column' => 'sort_order', 'kind' => 'number'],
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
            'entity_type' => 'Módulo',
            'scope' => 'Escopo',
            'key' => 'Chave',
            'label' => 'Rótulo',
            'type' => 'Tipo',
            'group' => 'Grupo',
            'sort_order' => 'Ordem',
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
            ['id' => 'text', 'name' => 'Texto'],
            ['id' => 'number', 'name' => 'Número'],
            ['id' => 'currency', 'name' => 'Moeda'],
            ['id' => 'date', 'name' => 'Data'],
            ['id' => 'boolean', 'name' => 'Sim/Não'],
            ['id' => 'select', 'name' => 'Lista'],
            ['id' => 'textarea', 'name' => 'Texto longo'],
        ];
    }

    public static function typeLabel(?string $value): string
    {
        return TqlSelectValues::label(self::typeValues(), $value);
    }
}
