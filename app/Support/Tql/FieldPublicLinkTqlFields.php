<?php

namespace App\Support\Tql;

class FieldPublicLinkTqlFields
{
    /**
     * @return array<string, array{column: string, kind: string}>
     */
    public static function definitions(): array
    {
        return [
            'purpose' => ['column' => 'purpose', 'kind' => 'select'],
            'token' => ['column' => 'token', 'kind' => 'text'],
            'expires_at' => ['column' => 'expires_at', 'kind' => 'date'],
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
            'purpose' => 'Finalidade',
            'token' => 'Token',
            'expires_at' => 'Expira em',
            'created_at' => 'Gerado em',
            'updated_at' => 'Atualizado em',
        ];
    }
}
