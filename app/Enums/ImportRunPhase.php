<?php

namespace App\Enums;

/**
 * Etapa de uma importação de cadastro. Controle técnico do assistente de importação (não é situação de negócio).
 */
enum ImportRunPhase: string
{
    case Analyzing = 'analyzing';
    case Mapping = 'mapping';
    case Validating = 'validating';
    case Review = 'review';
    case Importing = 'importing';
    case Completed = 'completed';
    case Failed = 'failed';

    public function label(): string
    {
        return match ($this) {
            self::Analyzing => 'Analisando arquivo',
            self::Mapping => 'Aguardando de/para',
            self::Validating => 'Simulando',
            self::Review => 'Em revisão',
            self::Importing => 'Importando',
            self::Completed => 'Concluída',
            self::Failed => 'Falhou',
        };
    }

    public function isRunning(): bool
    {
        return in_array($this, [self::Analyzing, self::Validating, self::Importing], true);
    }
}
