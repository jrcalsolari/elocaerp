<?php

namespace App\Ai\Capabilities\Probes\Field;

use App\Ai\Capabilities\CapabilityScope;
use App\Ai\Capabilities\Probes\CapabilityProbe;
use App\Ai\Capabilities\Probes\ProbeResult;

/**
 * Visitas em que o prazo de chegada (SLA) já venceu e o técnico ainda não iniciou o atendimento.
 */
class FieldSlaBreachProbe implements CapabilityProbe
{
    use FieldVisitQueries;

    public function key(): string
    {
        return 'field.sla_breach';
    }

    public function label(): string
    {
        return 'Visitas com prazo de chegada (SLA) estourado';
    }

    public function permission(): string
    {
        return 'field.visits.view';
    }

    public function supports(CapabilityScope $scope): bool
    {
        return $scope->domain === CapabilityScope::DOMAIN_FIELD && $scope->agentKey !== 'field-expenses';
    }

    public function run(CapabilityScope $scope): ProbeResult
    {
        $query = $this->openVisits($scope)
            ->whereIn('field_visits.status', ['pending', 'scheduled', 'en_route'])
            ->whereNotNull('field_visits.sla_on_site_due_at')
            ->where('field_visits.sla_on_site_due_at', '<', now());

        $count = (clone $query)->count();

        if ($count === 0) {
            return ProbeResult::clear($this, 'Nenhuma visita em aberto passou do prazo de chegada.');
        }

        $rows = (clone $query)->orderBy('field_visits.sla_on_site_due_at')->limit(10)
            ->get(['field_visits.id', 'field_visits.sequence', 'field_visits.sla_on_site_due_at', 'commercial_documents.number']);

        return ProbeResult::attention(
            $this,
            "{$count} visita(s) com o prazo de chegada no cliente já vencido.",
            $count,
            $this->visitRecords($rows),
            ['oldest_sla_due_at' => $rows->first()?->sla_on_site_due_at],
        );
    }
}
