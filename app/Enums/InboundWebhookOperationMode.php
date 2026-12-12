<?php

namespace App\Enums;

enum InboundWebhookOperationMode: string
{
    case CreateOnly = 'create_only';
    case Upsert = 'upsert';
    case UpdateOnly = 'update_only';

    public function label(): string
    {
        return match ($this) {
            self::CreateOnly => 'Só criar',
            self::Upsert => 'Criar ou atualizar',
            self::UpdateOnly => 'Só atualizar',
        };
    }

    public function description(): string
    {
        return match ($this) {
            self::CreateOnly => 'Cada evento gera um registro novo.',
            self::Upsert => 'Atualiza quando o ID externo já foi recebido; senão cria.',
            self::UpdateOnly => 'Só altera registros já vinculados; ignora IDs desconhecidos.',
        };
    }
}
