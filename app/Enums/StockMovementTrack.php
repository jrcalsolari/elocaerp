<?php

namespace App\Enums;

enum StockMovementTrack: string
{
    case Sale = 'sale';
    case Rental = 'rental';

    public function label(): string
    {
        return match ($this) {
            self::Sale => 'Venda',
            self::Rental => 'Locação',
        };
    }
}
