<?php

namespace App\Support\Tql;

final class PrintLayoutTqlFields
{
    /**
     * @return array<string, array{column: string, kind: string}>
     */
    public static function definitions(): array
    {
        return [
            'name' => ['column' => 'name', 'kind' => 'text'],
            'document_type' => ['column' => 'document_type', 'kind' => 'text'],
            'paper_preset' => ['column' => 'paper_preset', 'kind' => 'text'],
            'active' => ['column' => 'active', 'kind' => 'bool'],
            'is_default' => ['column' => 'is_default', 'kind' => 'bool'],
            'is_system' => ['column' => 'is_system', 'kind' => 'bool'],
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
            'document_type' => 'Tipo',
            'paper_preset' => 'Papel',
            'active' => 'Ativo',
            'is_default' => 'Padrão',
            'is_system' => 'Sistema',
            'created_at' => 'Cadastrado em',
        ];
    }
}
