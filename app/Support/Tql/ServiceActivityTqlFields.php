<?php

namespace App\Support\Tql;

class ServiceActivityTqlFields
{
    /**
     * @return array<string, array{column: string, kind: string}>
     */
    public static function definitions(): array
    {
        return [
            'service_code' => ['column' => 'service_code', 'kind' => 'text'],
            'description' => ['column' => 'description', 'kind' => 'text'],
            'iss_rate' => ['column' => 'iss_rate', 'kind' => 'number'],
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
            'service_code' => 'Código',
            'description' => 'Descrição',
            'iss_rate' => 'ISS %',
            'active' => 'Situação',
            'created_at' => 'Cadastrado em',
        ];
    }
}
