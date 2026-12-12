<?php

declare(strict_types=1);

namespace App\Enums;

enum AutomationSkipReason: string
{
    case FlowDisabled = 'flow_disabled';
    case ConditionNotMet = 'condition_not_met';
    case NoActionableSteps = 'no_actionable_steps';
    case DuplicateIdempotency = 'duplicate_idempotency';

    public function label(): string
    {
        return match ($this) {
            self::FlowDisabled => 'Fluxo desligado',
            self::ConditionNotMet => 'Condição não atendida',
            self::NoActionableSteps => 'Sem passos executáveis',
            self::DuplicateIdempotency => 'Disparo duplicado (idempotência)',
        };
    }

    public function summaryLine(): string
    {
        return match ($this) {
            self::FlowDisabled => 'O fluxo está desligado — nada foi executado.',
            self::ConditionNotMet => 'O registro não passou no filtro do fluxo — ramo sem ação.',
            self::NoActionableSteps => 'A condição passou, mas o diagrama não tem passos neste ramo.',
            self::DuplicateIdempotency => 'Este evento já foi processado recentemente (idempotência).',
        };
    }
}
