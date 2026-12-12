<?php

namespace App\Ai\Capabilities\Probes\Field;

use App\Ai\Capabilities\CapabilityScope;
use App\Ai\Capabilities\Probes\CapabilityProbe;
use App\Ai\Capabilities\Probes\ProbeResult;

/**
 * Visitas de campo com data agendada no passado que nem saíram para atendimento.
 */
class OverdueFieldVisitsProbe implements CapabilityProbe
{
    use FieldVisitQueries;

    public function key(): string
    {
        return 'field.overdue_visits';
    }

    public function label(): string
    {
        return 'Visitas agendadas que não foram iniciadas';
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
            ->whereIn('field_visits.status', ['pending', 'scheduled'])
            ->whereNotNull('field_visits.scheduled_at')
            ->where('field_visits.scheduled_at', '<', now()->startOfDay());

        $count = (clone $query)->count();

        if ($count === 0) {
            return ProbeResult::clear($this, 'Nenhuma visita com data agendada no passado ficou sem iniciar.');
        }

        $rows = (clone $query)->orderBy('field_visits.scheduled_at')->limit(10)
            ->get(['field_visits.id', 'field_visits.sequence', 'field_visits.scheduled_at', 'commercial_documents.number']);

        return ProbeResult::attention(
            $this,
            "{$count} visita(s) agendada(s) para dias anteriores ainda sem deslocamento ou início.",
            $count,
            $this->visitRecords($rows),
            ['oldest_scheduled_at' => $rows->first()?->scheduled_at],
        );
    }
}
