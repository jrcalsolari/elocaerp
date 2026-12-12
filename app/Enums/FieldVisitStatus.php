<?php

namespace App\Enums;

enum FieldVisitStatus: string
{
    case Pending = 'pending';
    case Scheduled = 'scheduled';
    case EnRoute = 'en_route';
    case InProgress = 'in_progress';
    case Paused = 'paused';
    case Completed = 'completed';
    case Impeded = 'impeded';
    case Cancelled = 'cancelled';

    public function label(): string
    {
        return match ($this) {
            self::Pending => 'Pendente',
            self::Scheduled => 'Agendada',
            self::EnRoute => 'Em deslocamento',
            self::InProgress => 'Em andamento',
            self::Paused => 'Pausada',
            self::Completed => 'Concluída',
            self::Impeded => 'Impedida',
            self::Cancelled => 'Cancelada',
        };
    }

    public function isTerminal(): bool
    {
        return in_array($this, [self::Completed, self::Impeded, self::Cancelled], true);
    }
}
