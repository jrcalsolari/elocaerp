<?php

namespace App\Enums;

enum StockMovementType: string
{
    case Adjustment = 'adjustment';
    case TransferIn = 'transfer_in';
    case TransferOut = 'transfer_out';
    case Entry = 'entry';
    case Exit = 'exit';

    public function label(): string
    {
        return match ($this) {
            self::Adjustment => 'Ajuste',
            self::TransferIn => 'Transferência entrada',
            self::TransferOut => 'Transferência saída',
            self::Entry => 'Entrada',
            self::Exit => 'Saída',
        };
    }
}
