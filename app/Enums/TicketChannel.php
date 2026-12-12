<?php

namespace App\Enums;

enum TicketChannel: string
{
    case Internal = 'internal';
    case Portal = 'portal';
    case Phone = 'phone';
    case Email = 'email';

    public function label(): string
    {
        return match ($this) {
            self::Internal => 'Interno',
            self::Portal => 'Portal',
            self::Phone => 'Telefone',
            self::Email => 'E-mail',
        };
    }
}
