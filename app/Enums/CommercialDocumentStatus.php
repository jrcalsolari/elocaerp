<?php

namespace App\Enums;

enum CommercialDocumentStatus: string
{
    case Draft = 'draft';
    case Pending = 'pending';
    case Approved = 'approved';
    case Active = 'active';
    case Completed = 'completed';
    case Cancelled = 'cancelled';

    public function label(): string
    {
        return match ($this) {
            self::Draft => 'Rascunho',
            self::Pending => 'Pendente',
            self::Approved => 'Aprovado',
            self::Active => 'Ativo',
            self::Completed => 'Concluído',
            self::Cancelled => 'Cancelado',
        };
    }
}
