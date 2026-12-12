<?php

namespace App\Enums;

enum TicketPriority: string
{
    case Critical = 'critical';
    case High = 'high';
    case Medium = 'medium';
    case Low = 'low';

    public function label(): string
    {
        return match ($this) {
            self::Critical => 'Crítica (P1)',
            self::High => 'Alta (P2)',
            self::Medium => 'Média (P3)',
            self::Low => 'Baixa (P4)',
        };
    }
}
