<?php

declare(strict_types=1);

namespace App\Enums;

enum ActivationImplantationPhase: string
{
    case Collecting = 'collecting';
    case Diagnostic = 'diagnostic';
    case Proposals = 'proposals';
    case Confirmation = 'confirmation';
    case Imported = 'imported';
    case Failed = 'failed';

    public function label(): string
    {
        return match ($this) {
            self::Collecting => 'Coleta',
            self::Diagnostic => 'Diagnóstico',
            self::Proposals => 'Propostas',
            self::Confirmation => 'Confirmação',
            self::Imported => 'Importado',
            self::Failed => 'Falha na importação',
        };
    }
}
