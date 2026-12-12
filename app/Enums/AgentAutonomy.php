<?php

namespace App\Enums;

enum AgentAutonomy: string
{
    case Observe = 'observe';
    case Fix = 'fix';
    case FullWork = 'full_work';

    public function label(): string
    {
        return match ($this) {
            self::Observe => 'Só apontar',
            self::Fix => 'Corrigir o que faltou',
            self::FullWork => 'Fazer o trabalho inteiro',
        };
    }
}
