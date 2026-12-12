<?php

namespace App\Enums;

enum ServiceOrderPriority: string
{
    case Low = 'low';
    case Medium = 'medium';
    case High = 'high';
    case Urgent = 'urgent';
    case VeryUrgent = 'very_urgent';

    public function label(): string
    {
        return match ($this) {
            self::Low => 'Baixa',
            self::Medium => 'Média',
            self::High => 'Alta',
            self::Urgent => 'Urgente',
            self::VeryUrgent => 'Muito urgente',
        };
    }

    /**
     * @return array<int, array{id: string, name: string}>
     */
    public static function catalog(): array
    {
        return collect(self::cases())
            ->map(fn (self $priority) => ['id' => $priority->value, 'name' => $priority->label()])
            ->all();
    }
}
