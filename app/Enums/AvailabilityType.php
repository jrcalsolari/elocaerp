<?php

namespace App\Enums;

enum AvailabilityType: string
{
    case Available = 'available';
    case Reserved = 'reserved';
    case Rented = 'rented';
    case Maintenance = 'maintenance';
    case Unavailable = 'unavailable';

    public function label(): string
    {
        return match ($this) {
            self::Available => 'Disponível',
            self::Reserved => 'Reservado',
            self::Rented => 'Locado',
            self::Maintenance => 'Manutenção',
            self::Unavailable => 'Indisponível',
        };
    }
}
