<?php

namespace App\Enums;

enum CnabFileStatus: string
{
    case Generated = 'generated';
    case Downloaded = 'downloaded';
    case Processed = 'processed';
    case Failed = 'failed';

    public function label(): string
    {
        return match ($this) {
            self::Generated => 'Gerado',
            self::Downloaded => 'Baixado',
            self::Processed => 'Processado',
            self::Failed => 'Falhou',
        };
    }
}
