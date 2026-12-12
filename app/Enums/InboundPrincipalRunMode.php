<?php

namespace App\Enums;

/**
 * Quando o destino principal do webhook (aba Geral + Mapeamento) roda em relação às ações condicionais.
 */
enum InboundPrincipalRunMode: string
{
    case Always = 'always';
    case Fallback = 'fallback';
    case Never = 'never';

    public function label(): string
    {
        return match ($this) {
            self::Always => 'Sempre, antes das ações',
            self::Fallback => 'Só quando nenhuma ação executar',
            self::Never => 'Desligado',
        };
    }

    public function description(): string
    {
        return match ($this) {
            self::Always => 'Todo evento grava no destino principal; as ações condicionais rodam em seguida e podem usar o registro dele.',
            self::Fallback => 'Funciona como o "senão" de um switch: grava no destino principal só se nenhuma ação condicional atender.',
            self::Never => 'Só as ações condicionais gravam; evento que não atende nenhuma fica como ignorado.',
        };
    }
}
