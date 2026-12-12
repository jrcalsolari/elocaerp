<?php

namespace App\Enums;

enum CommitmentType: string
{
    case Reservation = 'reservation';
    case Allocation = 'allocation';
    case Rental = 'rental';

    public function label(): string
    {
        return match ($this) {
            self::Reservation => 'Reserva',
            self::Allocation => 'Alocação',
            self::Rental => 'Locação',
        };
    }
}
