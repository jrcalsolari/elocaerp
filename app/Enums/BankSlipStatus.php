<?php

namespace App\Enums;

enum BankSlipStatus: string
{
    case Draft = 'draft';
    case Remitted = 'remitted';
    case Registered = 'registered';
    case WriteOffPending = 'write_off_pending';
    case Rejected = 'rejected';
    case Paid = 'paid';
    case WrittenOff = 'written_off';
    case Protested = 'protested';
    case Negativated = 'negativated';
    case Cancelled = 'cancelled';

    public function label(): string
    {
        return match ($this) {
            self::Draft => 'Rascunho',
            self::Remitted => 'Remessado',
            self::Registered => 'Registrado',
            self::WriteOffPending => 'Pendente baixa no banco',
            self::Rejected => 'Rejeitado',
            self::Paid => 'Pago',
            self::WrittenOff => 'Baixado no banco',
            self::Protested => 'Protestado',
            self::Negativated => 'Negativado',
            self::Cancelled => 'Cancelado',
        };
    }

    public function hasBankRegistration(): bool
    {
        return in_array($this, [
            self::Remitted,
            self::Registered,
            self::WriteOffPending,
            self::Paid,
            self::WrittenOff,
            self::Protested,
            self::Negativated,
        ], true);
    }

    public function canLocalCancelOnReversal(): bool
    {
        return in_array($this, [
            self::Draft,
            self::Rejected,
            self::Cancelled,
        ], true);
    }
}
