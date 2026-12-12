<?php

namespace App\Enums;

enum TicketOccurrenceType: string
{
    case Comment = 'comment';
    case StatusChange = 'status_change';
    case Assignment = 'assignment';
    case SlaEvent = 'sla_event';
    case OsCreated = 'os_created';
    case Attachment = 'attachment';
    case Reopen = 'reopen';

    public function label(): string
    {
        return match ($this) {
            self::Comment => 'Comentário',
            self::StatusChange => 'Mudança de situação',
            self::Assignment => 'Atribuição',
            self::SlaEvent => 'SLA',
            self::OsCreated => 'O.S. gerada',
            self::Attachment => 'Anexo',
            self::Reopen => 'Reabertura',
        };
    }
}
