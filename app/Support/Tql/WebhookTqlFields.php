<?php

namespace App\Support\Tql;

class WebhookTqlFields
{
    public static function definitions(): array
    {
        return [
            'url' => ['column' => 'url', 'kind' => 'text'],
            'event' => ['column' => 'event', 'kind' => 'select'],
            'active' => ['column' => 'active', 'kind' => 'bool'],
            'last_triggered_at' => ['column' => 'last_triggered_at', 'kind' => 'date'],
            'created_at' => ['column' => 'created_at', 'kind' => 'date'],
        ];
    }

    public static function labels(): array
    {
        return [
            'url' => 'URL',
            'event' => 'Evento',
            'active' => 'Ativo',
            'last_triggered_at' => 'Último disparo',
            'created_at' => 'Cadastrado em',
        ];
    }
}
