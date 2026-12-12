<?php

namespace App\Enums;

enum OperationalMovementType: string
{
    case Shipment = 'shipment';
    case Return = 'return';

    public function label(): string
    {
        return match ($this) {
            self::Shipment => 'Envio',
            self::Return => 'Retorno',
        };
    }
}
