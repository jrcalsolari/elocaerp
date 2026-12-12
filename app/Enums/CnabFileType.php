<?php

namespace App\Enums;

enum CnabFileType: string
{
    case Remittance = 'remittance';
    case Return = 'return';

    public function label(): string
    {
        return match ($this) {
            self::Remittance => 'Remessa',
            self::Return => 'Retorno',
        };
    }
}
