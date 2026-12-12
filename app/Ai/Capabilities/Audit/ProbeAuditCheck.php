<?php

namespace App\Ai\Capabilities\Audit;

use App\Ai\Capabilities\CapabilityScope;
use App\Ai\Capabilities\Probes\CapabilityProbe;

/**
 * Reaproveita um probe determinístico como verificação de auditoria (mesma regra, sem duplicar consulta).
 */
final class ProbeAuditCheck implements AuditCheck
{
    /**
     * @param  array{tool: string, label: string}|null  $correction
     */
    public function __construct(
        private readonly CapabilityProbe $probe,
        private readonly string $severity,
        private readonly ?array $correction = null,
    ) {}

    public function probe(): CapabilityProbe
    {
        return $this->probe;
    }

    /**
     * Correção fixa da verificação (probes reaproveitados sempre têm a mesma).
     *
     * @return array{tool: string, label: string}|null
     */
    public function correction(): ?array
    {
        return $this->correction;
    }

    public function key(): string
    {
        return $this->probe->key();
    }

    public function label(): string
    {
        return $this->probe->label();
    }

    public function permission(): string
    {
        return $this->probe->permission();
    }

    public function supports(CapabilityScope $scope): bool
    {
        return $this->probe->supports($scope);
    }

    public function run(CapabilityScope $scope): AuditResult
    {
        $result = $this->probe->run($scope);

        if (! $result->attention) {
            return AuditResult::passed($this, $result->summary);
        }

        return AuditResult::failed($this, $result->summary, $this->severity, $result->count, $result->records, $this->correction);
    }
}
