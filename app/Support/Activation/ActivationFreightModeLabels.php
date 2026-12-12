<?php

declare(strict_types=1);

namespace App\Support\Activation;

final class ActivationFreightModeLabels
{
    /**
     * @var array<string, string>
     */
    private const LABELS = [
        '0' => 'Emitente (CIF)',
        '1' => 'Destinatário (FOB)',
        '2' => 'Terceiros',
        '3' => 'Próprio emitente',
        '4' => 'Próprio destinatário',
        '9' => 'Sem frete',
    ];

    public static function label(?string $mode): string
    {
        $key = trim((string) $mode);

        return self::LABELS[$key] ?? ($key === '' ? 'Não informado' : "Modalidade {$key}");
    }
}
