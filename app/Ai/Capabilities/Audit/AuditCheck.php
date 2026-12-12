<?php

namespace App\Ai\Capabilities\Audit;

use App\Ai\Capabilities\CapabilityScope;

/**
 * Verificação determinística de integridade usada pela ferramenta "Auditar".
 * A regra decide aprovado/reprovado; a IA só explica, contextualiza e prioriza.
 */
interface AuditCheck
{
    public function key(): string;

    public function label(): string;

    public function permission(): string;

    public function supports(CapabilityScope $scope): bool;

    public function run(CapabilityScope $scope): AuditResult;
}
