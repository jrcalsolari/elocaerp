<?php

namespace App\Ai\Catalog;

use App\Enums\EntityType;

final class CustomFieldAgentSchema
{
    /**
     * @return array<string, mixed>
     */
    public function build(): array
    {
        $entityTypes = collect(EntityType::cases())
            ->map(fn (EntityType $type) => [
                'value' => $type->value,
                'label' => $type->label(),
            ])
            ->values()
            ->all();

        return [
            'domain' => 'custom_field_definitions',
            'entity_types' => $entityTypes,
            'field_types' => ['text', 'number', 'currency', 'date', 'boolean', 'select', 'textarea'],
            'modelo' => [
                'tabela' => 'custom_field_definitions',
                'campos' => [
                    'entity_type' => 'Módulo (EntityType)',
                    'scope' => 'Escopo — obrigatório para partner e financial_title',
                    'key' => 'Chave única por entity_type+scope (alpha_dash)',
                    'label' => 'Rótulo (obrigatório)',
                    'type' => 'Tipo: text, number, currency, date, boolean, select, textarea',
                    'group' => 'Grupo/aba opcional',
                    'sort_order' => 'Ordem',
                    'active' => 'Ativo',
                ],
            ],
            'tools' => [
                'get_custom_field_schema' => 'Este catálogo',
                'query_custom_fields' => 'Listar campos extras',
                'create_custom_field' => 'Criar (com confirmação na UI)',
                'update_custom_field' => 'Atualizar (com confirmação na UI)',
                'delete_custom_field' => 'Excluir (confirmação UI)',
            ],
        ];
    }
}
