<?php

namespace App\Enums;

enum TaxRegime: string
{
    case SimplesNacional = 'simples_nacional';
    case LucroPresumido = 'lucro_presumido';
    case LucroReal = 'lucro_real';
    case Legacy = 'legacy';
    case Transition = 'transition';
    case Reform = 'reform';

    public function label(): string
    {
        return match ($this) {
            self::SimplesNacional => 'Simples Nacional',
            self::LucroPresumido => 'Lucro Presumido',
            self::LucroReal => 'Lucro Real',
            self::Legacy => 'Legado',
            self::Transition => 'Transição',
            self::Reform => 'Reforma',
        };
    }

    public function isSimples(): bool
    {
        return $this === self::SimplesNacional;
    }

    public function isNonCumulative(): bool
    {
        return $this === self::LucroReal;
    }

    public static function fromBranch(?string $value): self
    {
        return self::tryFrom((string) $value) ?? self::LucroPresumido;
    }
}
