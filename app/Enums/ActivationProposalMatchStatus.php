<?php

declare(strict_types=1);

namespace App\Enums;

enum ActivationProposalMatchStatus: string
{
    case New = 'new';
    case Existing = 'existing';
    case Role = 'role';
    case Conflict = 'conflict';

    public function label(): string
    {
        return match ($this) {
            self::New => 'Novo',
            self::Existing => 'Existente',
            self::Role => 'Papel adicional',
            self::Conflict => 'Conflito',
        };
    }
}
