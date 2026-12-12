<?php

namespace App\Enums;

/**
 * Chaves técnicas do ciclo de vida de um evento recebido; o rótulo exibido vem de status_definitions.
 */
enum InboundWebhookDeliveryStatus: string
{
    case Received = 'received';
    case Processing = 'processing';
    case Succeeded = 'succeeded';
    case Filtered = 'filtered';
    case Locked = 'locked';
    case Failed = 'failed';
    case Rejected = 'rejected';
    case Captured = 'captured';

    public function label(): string
    {
        return match ($this) {
            self::Received => 'Recebido',
            self::Processing => 'Processando',
            self::Succeeded => 'Concluído',
            self::Filtered => 'Ignorado pelo filtro',
            self::Locked => 'Bloqueado pela situação',
            self::Failed => 'Falhou',
            self::Rejected => 'Rejeitado',
            self::Captured => 'Amostra capturada',
        };
    }

    public function isFinal(): bool
    {
        return ! in_array($this, [self::Received, self::Processing], true);
    }
}
