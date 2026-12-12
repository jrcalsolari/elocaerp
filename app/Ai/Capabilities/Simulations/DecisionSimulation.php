<?php

namespace App\Ai\Capabilities\Simulations;

use App\Ai\Capabilities\CapabilityScope;

/**
 * Simulação determinística: valores-base reais do ERP + parâmetros ajustáveis + fórmulas seguras.
 * Nada é gravado; o navegador recalcula as fórmulas enquanto o usuário mexe nos controles.
 */
interface DecisionSimulation
{
    public function key(): string;

    public function label(): string;

    public function description(): string;

    public function permission(): string;

    public function isApplicable(CapabilityScope $scope): bool;

    /**
     * Monta a simulação a partir dos dados reais; null quando faltam dados para simular.
     */
    public function build(CapabilityScope $scope): ?SimulationSpec;
}
