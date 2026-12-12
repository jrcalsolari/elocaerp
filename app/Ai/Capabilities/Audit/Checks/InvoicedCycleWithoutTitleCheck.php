<?php

namespace App\Ai\Capabilities\Audit\Checks;

use App\Ai\Capabilities\Audit\AuditCheck;
use App\Ai\Capabilities\Audit\AuditResult;
use App\Ai\Capabilities\CapabilityScope;
use App\Ai\Capabilities\Probes\ScopesProbeQueries;

/**
 * Ciclo de faturamento marcado como faturado sem nenhum título a receber vinculado:
 * o faturamento aparece como feito, mas não há cobrança.
 */
class InvoicedCycleWithoutTitleCheck implements AuditCheck
{
    use ScopesProbeQueries;

    public function key(): string
    {
        return 'audit.invoiced_cycle_without_title';
    }

    public function label(): string
    {
        return 'Ciclos faturados sem título a receber';
    }

    public function permission(): string
    {
        return 'fiscal.billing.invoice';
    }

    public function supports(CapabilityScope $scope): bool
    {
        return $scope->agentKey === 'billing-cycles'
            || ($scope->domain === CapabilityScope::DOMAIN_COMMERCIAL && in_array($scope->documentType, ['rental', null], true));
    }

    public function run(CapabilityScope $scope): AuditResult
    {
        $query = $this->table('billing_cycles')
            ->join('commercial_documents', 'commercial_documents.id', '=', 'billing_cycles.commercial_document_id')
            ->whereNull('commercial_documents.deleted_at')
            ->where('billing_cycles.status', 'invoiced')
            ->whereNotExists(fn ($sub) => $sub->selectRaw('1')
                ->from('financial_titles')
                ->whereColumn('financial_titles.billing_cycle_id', 'billing_cycles.id')
                ->whereNull('financial_titles.deleted_at'));

        $this->scopeBranches($query, 'commercial_documents.branch_id');

        if ($documentId = $scope->recordId('commercial_document')) {
            $query->where('commercial_documents.id', $documentId);
        }

        if ($cycleId = $scope->recordId('billing_cycle')) {
            $query->where('billing_cycles.id', $cycleId);
        }

        $count = (clone $query)->count();

        if ($count === 0) {
            return AuditResult::passed($this, 'Todo ciclo faturado tem título a receber vinculado.');
        }

        $rows = (clone $query)->orderByDesc('billing_cycles.period_end')->limit(10)
            ->get(['billing_cycles.id', 'billing_cycles.cycle_number', 'commercial_documents.number']);

        return AuditResult::failed(
            $this,
            "{$count} ciclo(s) marcado(s) como faturado(s) sem título a receber: a cobrança não foi gerada.",
            'high',
            $count,
            $rows->map(fn ($row) => [
                'entity_type' => 'billing_cycle',
                'id' => $row->id,
                'label' => "Locação {$row->number} · ciclo {$row->cycle_number}",
            ])->all(),
        );
    }
}
