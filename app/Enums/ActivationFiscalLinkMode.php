<?php

declare(strict_types=1);

namespace App\Enums;

enum ActivationFiscalLinkMode: string
{
    case Created = 'created';
    case Reused = 'reused';

    public function label(): string
    {
        return match ($this) {
            self::Created => 'Criado pelo Implanter Agent',
            self::Reused => 'Reutilizado',
        };
    }
}
