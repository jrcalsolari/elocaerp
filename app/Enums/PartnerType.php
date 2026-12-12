<?php

namespace App\Enums;

enum PartnerType: string
{
    case Pf = 'pf';
    case Pj = 'pj';
    case Foreign = 'foreign';
    case Simplified = 'simplified';

    public function label(): string
    {
        return match ($this) {
            self::Pf => 'Pessoa física',
            self::Pj => 'Pessoa jurídica',
            self::Foreign => 'Estrangeiro',
            self::Simplified => 'Simplificado',
        };
    }
}
