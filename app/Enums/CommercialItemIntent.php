<?php

namespace App\Enums;

enum CommercialItemIntent: string
{
    case Sale = 'sale';
    case Rental = 'rental';
    case Service = 'service';

    public function label(): string
    {
        return match ($this) {
            self::Sale => 'Venda',
            self::Rental => 'Locação',
            self::Service => 'Serviço',
        };
    }
}
