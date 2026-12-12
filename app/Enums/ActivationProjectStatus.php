<?php

declare(strict_types=1);

namespace App\Enums;

enum ActivationProjectStatus: string
{
    case Draft = 'draft';
    case Collecting = 'collecting';
    case Ready = 'ready';

    public function label(): string
    {
        return match ($this) {
            self::Draft => 'Rascunho',
            self::Collecting => 'Em coleta',
            self::Ready => 'Pronto',
        };
    }
}
