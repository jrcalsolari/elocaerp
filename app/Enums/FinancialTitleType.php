<?php

namespace App\Enums;

enum FinancialTitleType: string
{
    case Receivable = 'receivable';
    case Payable = 'payable';

    public function label(): string
    {
        return match ($this) {
            self::Receivable => 'Conta a receber',
            self::Payable => 'Conta a pagar',
        };
    }
}
