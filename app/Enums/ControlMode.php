<?php

namespace App\Enums;

enum ControlMode: string
{
    case Serialized = 'serialized';
    case QuantityTracked = 'quantity_tracked';
    case QuantityUntracked = 'quantity_untracked';
    case Service = 'service';
    case Property = 'property';
    case Kit = 'kit';

    public function label(): string
    {
        return match ($this) {
            self::Serialized => 'Seriado',
            self::QuantityTracked => 'Quantidade controlada',
            self::QuantityUntracked => 'Quantidade não controlada',
            self::Service => 'Serviço',
            self::Property => 'Imóvel/ativo',
            self::Kit => 'Kit',
        };
    }
}
