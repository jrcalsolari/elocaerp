<?php

namespace App\Support\Tql;

class SlaPolicyTqlFields
{
    /**
     * @return array<string, array{column: string, kind: string}>
     */
    public static function definitions(): array
    {
        return [
            'name' => ['column' => 'name', 'kind' => 'text'],
            'is_default' => ['column' => 'is_default', 'kind' => 'bool'],
            'pause_on_waiting' => ['column' => 'pause_on_waiting', 'kind' => 'bool'],
            'use_business_hours' => ['column' => 'use_business_hours', 'kind' => 'bool'],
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
            'is_default' => 'Padrão',
            'pause_on_waiting' => 'Pausa em aguardando',
            'use_business_hours' => 'Hora útil',
            'created_at' => 'Cadastrado em',
        ];
    }
}
