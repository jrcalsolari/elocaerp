<?php

namespace App\Support\Tql;

use App\Enums\EntityType;

class StatusDefinitionTqlFields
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
            'key' => ['column' => 'key', 'kind' => 'text'],
            'label' => ['column' => 'label', 'kind' => 'text'],
            'color' => [
                'column' => 'color',
                'kind' => 'select',
                'values' => [
                    ['id' => 'gray', 'name' => 'Cinza'],
                    ['id' => 'green', 'name' => 'Verde'],
                    ['id' => 'red', 'name' => 'Vermelho'],
                    ['id' => 'amber', 'name' => 'Âmbar'],
                    ['id' => 'blue', 'name' => 'Azul'],
                    ['id' => 'indigo', 'name' => 'Índigo'],
                    ['id' => 'purple', 'name' => 'Roxo'],
                ],
            ],
            'is_default' => ['column' => 'is_default', 'kind' => 'bool'],
            'is_active' => ['column' => 'is_active', 'kind' => 'bool'],
            'affects_stock' => ['column' => 'affects_stock', 'kind' => 'bool'],
            'affects_financial' => ['column' => 'affects_financial', 'kind' => 'bool'],
            'blocks_editing' => ['column' => 'blocks_editing', 'kind' => 'bool'],
            'show_in_listing' => ['column' => 'show_in_listing', 'kind' => 'bool'],
            'sort_order' => ['column' => 'sort_order', 'kind' => 'number'],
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
            'key' => 'Chave',
            'label' => 'Rótulo',
            'color' => 'Cor',
            'is_default' => 'Padrão',
            'is_active' => 'Ativo',
            'affects_stock' => 'Afeta estoque',
            'affects_financial' => 'Afeta financeiro',
            'blocks_editing' => 'Bloqueia edição',
            'show_in_listing' => 'Exibir na listagem',
            'sort_order' => 'Ordem',
            'created_at' => 'Cadastrado em',
        ];
    }
}
