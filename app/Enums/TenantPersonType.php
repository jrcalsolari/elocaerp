<?php

namespace App\Enums;

enum TenantPersonType: string
{
    case Pf = 'pf';
    case Pj = 'pj';

    public function label(): string
    {
        return match ($this) {
            self::Pf => 'Pessoa física',
            self::Pj => 'Pessoa jurídica',
        };
    }
}
