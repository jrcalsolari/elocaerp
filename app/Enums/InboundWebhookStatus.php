<?php

namespace App\Enums;

/**
 * Chaves técnicas do status de um webhook de entrada; o rótulo exibido vem de status_definitions.
 */
enum InboundWebhookStatus: string
{
    case Active = 'active';
    case Paused = 'paused';

    public function label(): string
    {
        return match ($this) {
            self::Active => 'Ativo',
            self::Paused => 'Pausado',
        };
    }
}
