<?php

declare(strict_types=1);

namespace App\Enums;

enum ActivationFiscalReviewStatus: string
{
    case Pending = 'pending';
    case Scheduled = 'scheduled';
    case Running = 'running';
    case AwaitingCadastros = 'awaiting_cadastros';
    case Completed = 'completed';
    case Failed = 'failed';
    case Waived = 'waived';

    public function label(): string
    {
        return match ($this) {
            self::Pending => 'Aguardando análise',
            self::Scheduled => 'Na fila',
            self::Running => 'Em análise',
            self::AwaitingCadastros => 'Aguardando cadastros',
            self::Completed => 'Concluída',
            self::Failed => 'Falhou',
            self::Waived => 'Dispensada',
        };
    }
}
