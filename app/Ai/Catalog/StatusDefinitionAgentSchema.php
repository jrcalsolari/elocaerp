<?php

namespace App\Ai\Catalog;

use App\Enums\EntityType;

final class StatusDefinitionAgentSchema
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
            'domain' => 'status_definitions',
            'entity_types' => $entityTypes,
            'colors' => ['gray', 'green', 'red', 'amber', 'blue', 'indigo', 'purple'],
            'modelo' => [
                'tabela' => 'status_definitions',
                'campos' => [
                    'entity_type' => 'Módulo (EntityType)',
                    'key' => 'Chave única por módulo (alpha_dash, max 50)',
                    'label' => 'Rótulo exibido (obrigatório)',
                    'color' => 'Cor do badge (gray, green, red, amber, blue, indigo, purple)',
                    'is_default' => 'Padrão do módulo — desmarca outros do mesmo entity_type',
                    'is_active' => 'Ativo',
                    'affects_stock' => 'Afeta estoque',
                    'affects_financial' => 'Confirma lançamento financeiro',
                    'blocks_editing' => 'Bloqueia edição do registro',
                    'show_in_listing' => 'Exibir na listagem',
                    'sort_order' => 'Ordem de exibição',
                ],
            ],
            'tools' => [
                'get_status_definition_schema' => 'Este catálogo',
                'query_status_definitions' => 'Listar situações',
                'create_status_definition' => 'Criar (com confirmação na UI)',
                'update_status_definition' => 'Atualizar (com confirmação na UI)',
                'delete_status_definition' => 'Excluir (confirmação UI)',
            ],
            'regras' => [
                'key' => 'Único por entity_type — consulte query_status_definitions antes de criar',
                'is_default' => 'Ao marcar is_default, outros do mesmo módulo perdem o padrão',
            ],
        ];
    }
}
