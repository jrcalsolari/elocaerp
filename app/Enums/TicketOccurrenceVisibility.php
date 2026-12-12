<?php

namespace App\Enums;

enum TicketOccurrenceVisibility: string
{
    case Internal = 'internal';
    case Public = 'public';

    public function label(): string
    {
        return match ($this) {
            self::Internal => 'Interno',
            self::Public => 'Público',
        };
    }
}
