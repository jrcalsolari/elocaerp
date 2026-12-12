<?php

namespace App\Enums;

enum CnabRemittanceMovement: string
{
    case Entry = '01';
    case WriteOff = '02';
    case DueDateChange = '06';
    case Protest = '09';

    public function label(): string
    {
        return match ($this) {
            self::Entry => 'Entrada de título',
            self::WriteOff => 'Pedido de baixa',
            self::DueDateChange => 'Alteração de vencimento',
            self::Protest => 'Protestar',
        };
    }
}
