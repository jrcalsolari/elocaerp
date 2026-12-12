<?php

declare(strict_types=1);

namespace App\Enums;

enum RecordOrigin: string
{
    case ActivationImport = 'activation_import';

    public function label(): string
    {
        return match ($this) {
            self::ActivationImport => 'Importação do Implanter Agent',
        };
    }
}
