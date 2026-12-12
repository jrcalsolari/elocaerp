<?php

namespace App\Enums;

enum TicketCategory: string
{
    case EquipmentFailure = 'equipment_failure';
    case Replacement = 'replacement';
    case Visit = 'visit';
    case Question = 'question';
    case Billing = 'billing';
    case DeliveryPickup = 'delivery_pickup';
    case Other = 'other';

    public function label(): string
    {
        return match ($this) {
            self::EquipmentFailure => 'Falha de equipamento',
            self::Replacement => 'Substituição',
            self::Visit => 'Visita técnica',
            self::Question => 'Dúvida',
            self::Billing => 'Cobrança',
            self::DeliveryPickup => 'Entrega / retirada',
            self::Other => 'Outro',
        };
    }
}
