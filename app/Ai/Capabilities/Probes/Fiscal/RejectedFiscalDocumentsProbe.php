<?php

namespace App\Ai\Capabilities\Probes\Fiscal;

use App\Ai\Capabilities\CapabilityScope;
use App\Ai\Capabilities\Probes\CapabilityProbe;
use App\Ai\Capabilities\Probes\ProbeResult;
use App\Ai\Capabilities\Probes\ScopesProbeQueries;

/**
 * Documentos fiscais rejeitados ou denegados que continuam sem regularização.
 */
class RejectedFiscalDocumentsProbe implements CapabilityProbe
{
    use ScopesProbeQueries;

    public function key(): string
    {
        return 'fiscal.rejected_documents';
    }

    public function label(): string
    {
        return 'Documentos fiscais rejeitados ou denegados';
    }

    public function permission(): string
    {
        return 'fiscal.documents.view';
    }

    public function supports(CapabilityScope $scope): bool
    {
        return $scope->domain === CapabilityScope::DOMAIN_FISCAL || $scope->agentKey === 'billing-cycles';
    }

    public function run(CapabilityScope $scope): ProbeResult
    {
        $query = $this->table('fiscal_documents')
            ->whereNull('deleted_at')
            ->whereIn('status', ['rejected', 'denied']);

        $this->scopeBranches($query, 'branch_id');

        if ($fiscalDocumentId = $scope->recordId('fiscal_document')) {
            $query->where('id', $fiscalDocumentId);
        }

        $count = (clone $query)->count();

        if ($count === 0) {
            return ProbeResult::clear($this, 'Nenhum documento fiscal rejeitado ou denegado aguardando regularização.');
        }

        $total = (float) (clone $query)->sum('total');
        $rows = (clone $query)->orderByDesc('updated_at')->limit(10)->get(['id', 'type', 'number', 'status_message']);

        return ProbeResult::attention(
            $this,
            "{$count} documento(s) fiscal(is) rejeitado(s) ou denegado(s), somando {$this->money($total)} sem documento válido.",
            $count,
            $rows->map(fn ($row) => [
                'entity_type' => 'fiscal_document',
                'id' => $row->id,
                'label' => strtoupper((string) $row->type).' '.($row->number ?: 'sem número'),
            ])->all(),
            [
                'total_documented' => round($total, 2),
                'latest_messages' => $rows->pluck('status_message')->filter()->unique()->take(3)->values()->all(),
            ],
        );
    }
}
