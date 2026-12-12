<?php

declare(strict_types=1);

namespace App\Enums;

enum ActivationFileState: string
{
    case Received = 'received';
    case Interpreted = 'interpreted';
    case Validated = 'validated';
    case Staged = 'staged';
    case Effected = 'effected';
    case Skipped = 'skipped';
    case Error = 'error';

    public function label(): string
    {
        return match ($this) {
            self::Received => 'Recebido',
            self::Interpreted => 'Interpretado',
            self::Validated => 'Validado',
            self::Staged => 'Pronto para implantação',
            self::Effected => 'Efetivado',
            self::Skipped => 'Ignorado',
            self::Error => 'Erro',
        };
    }
}
