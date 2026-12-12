<?php

namespace App\Enums;

enum FinancialTitleChargeKind: string
{
    case LateReturnPenalty = 'late_return_penalty';
    case EarlyTerminationPenalty = 'early_termination_penalty';
    case AdjustmentDifference = 'adjustment_difference';

    public function label(): string
    {
        return match ($this) {
            self::LateReturnPenalty => 'Multa por atraso na devolução',
            self::EarlyTerminationPenalty => 'Multa rescisória',
            self::AdjustmentDifference => 'Diferença de reajuste',
        };
    }
}
