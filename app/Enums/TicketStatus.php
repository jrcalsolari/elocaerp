<?php

namespace App\Enums;

enum TicketStatus: string
{
    case Open = 'open';
    case InProgress = 'in_progress';
    case Waiting = 'waiting';
    case Resolved = 'resolved';
    case Closed = 'closed';
    case Cancelled = 'cancelled';

    public function label(): string
    {
        return match ($this) {
            self::Open => 'Aberto',
            self::InProgress => 'Em atendimento',
            self::Waiting => 'Aguardando',
            self::Resolved => 'Resolvido',
            self::Closed => 'Encerrado',
            self::Cancelled => 'Cancelado',
        };
    }

    /**
     * @return list<string>
     */
    public function allowedTransitions(): array
    {
        return match ($this) {
            self::Open => [self::InProgress->value, self::Waiting->value, self::Cancelled->value],
            self::InProgress => [self::Waiting->value, self::Resolved->value, self::Cancelled->value],
            self::Waiting => [self::InProgress->value, self::Resolved->value, self::Cancelled->value],
            self::Resolved => [self::Closed->value, self::InProgress->value],
            self::Closed => [],
            self::Cancelled => [],
        };
    }
}
