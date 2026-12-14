<?php

namespace App\Ai\Usage;

/**
 * Resultado do cálculo de custo de uma chamada de IA (valores decimais em string, nunca float).
 */
final readonly class AiCostResult
{
    public function __construct(
        public ?string $costUsd,
        public ?string $pricingId,
        public bool $pricingMissing,
    ) {}

    public static function missing(): self
    {
        return new self(null, null, true);
    }
}
