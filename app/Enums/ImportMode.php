<?php

namespace App\Enums;

/**
 * O que fazer quando a linha do arquivo corresponde a um registro existente (pela chave escolhida).
 */
enum ImportMode: string
{
    case CreateOnly = 'create_only';
    case Upsert = 'upsert';
    case UpdateOnly = 'update_only';

    public function label(): string
    {
        return match ($this) {
            self::CreateOnly => 'Só criar novos',
            self::Upsert => 'Criar e atualizar existentes',
            self::UpdateOnly => 'Só atualizar existentes',
        };
    }
}
