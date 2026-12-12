<?php

namespace App\Enums;

enum CnabOccurrenceEvent: string
{
    case RemittanceGenerated = 'remittance_generated';
    case WriteOffRequested = 'write_off_requested';
    case Registered = 'registered';
    case Rejected = 'rejected';
    case Paid = 'paid';
    case WrittenOff = 'written_off';
    case ProtestScheduled = 'protest_scheduled';
    case Protested = 'protested';
    case Negativated = 'negativated';
    case DueDateChanged = 'due_date_changed';
    case InstructionRejected = 'instruction_rejected';

    public function label(): string
    {
        return match ($this) {
            self::RemittanceGenerated => 'Remessa gerada',
            self::WriteOffRequested => 'Baixa solicitada',
            self::Registered => 'Entrada confirmada',
            self::Rejected => 'Entrada rejeitada',
            self::Paid => 'Liquidação',
            self::WrittenOff => 'Baixa bancária',
            self::ProtestScheduled => 'Protesto agendado',
            self::Protested => 'Protestado',
            self::Negativated => 'Negativado',
            self::DueDateChanged => 'Vencimento alterado',
            self::InstructionRejected => 'Instrução rejeitada',
        };
    }
}
