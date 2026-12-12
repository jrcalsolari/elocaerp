<?php

namespace App\Support\Tql;

class FieldPendingTqlFields
{
    /**
     * @return array<string, array{column: string, kind: string}>
     */
    public static function definitions(): array
    {
        return [
            'title' => ['column' => 'title', 'kind' => 'text'],
            'description' => ['column' => 'description', 'kind' => 'text'],
            'status' => ['column' => 'status', 'kind' => 'select'],
            'serviceOrder' => ['column' => 'commercial_document_id', 'kind' => 'relation'],
            'visit' => ['column' => 'field_visit_id', 'kind' => 'relation'],
            'asset' => ['column' => 'asset_id', 'kind' => 'relation'],
            'visible_to_customer' => ['column' => 'visible_to_customer', 'kind' => 'select'],
            'due_at' => ['column' => 'due_at', 'kind' => 'date'],
            'resolved_at' => ['column' => 'resolved_at', 'kind' => 'date'],
            'created_at' => ['column' => 'created_at', 'kind' => 'date'],
            'updated_at' => ['column' => 'updated_at', 'kind' => 'date'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function labels(): array
    {
        return [
            'title' => 'Título',
            'description' => 'Descrição',
            'status' => 'Situação',
            'serviceOrder' => 'Ordem de serviço',
            'visit' => 'Visita',
            'asset' => 'Equipamento / bem',
            'visible_to_customer' => 'Visível ao cliente',
            'due_at' => 'Vencimento',
            'resolved_at' => 'Resolvida em',
            'created_at' => 'Cadastrado em',
            'updated_at' => 'Atualizado em',
        ];
    }
}
