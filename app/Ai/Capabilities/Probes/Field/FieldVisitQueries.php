<?php

namespace App\Ai\Capabilities\Probes\Field;

use App\Ai\Capabilities\CapabilityScope;
use App\Ai\Capabilities\Probes\ScopesProbeQueries;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;

/**
 * Base comum dos probes de visitas: visitas não arquivadas da O.S., restritas às filiais do usuário.
 */
trait FieldVisitQueries
{
    use ScopesProbeQueries;

    protected function openVisits(CapabilityScope $scope): Builder
    {
        $query = $this->table('field_visits')
            ->join('commercial_documents', 'commercial_documents.id', '=', 'field_visits.commercial_document_id')
            ->whereNull('commercial_documents.deleted_at')
            ->whereNull('field_visits.archived_at');

        $this->scopeBranches($query, 'commercial_documents.branch_id');

        if ($visitId = $scope->recordId('field_visit')) {
            $query->where('field_visits.id', $visitId);
        }

        return $query;
    }

    /**
     * @param  Collection<int, object>  $rows
     * @return list<array{entity_type: string, id: string, label: string}>
     */
    protected function visitRecords(Collection $rows): array
    {
        return $rows->map(fn ($row) => [
            'entity_type' => 'field_visit',
            'id' => $row->id,
            'label' => trim(($row->number ? "O.S. {$row->number} · " : '').'visita #'.$row->sequence),
        ])->values()->all();
    }
}
