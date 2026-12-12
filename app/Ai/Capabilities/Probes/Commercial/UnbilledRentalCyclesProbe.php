<?php

namespace App\Ai\Capabilities\Probes\Commercial;

use App\Ai\Capabilities\CapabilityScope;
use App\Ai\Capabilities\Probes\CapabilityProbe;
use App\Ai\Capabilities\Probes\ProbeResult;
use App\Ai\Capabilities\Probes\ScopesProbeQueries;

/**
 * Ciclos de faturamento de locação com período já encerrado e sem título gerado (receita usada e não cobrada).
 */
class UnbilledRentalCyclesProbe implements CapabilityProbe
{
    use ScopesProbeQueries;

    public function key(): string
    {
        return 'commercial.unbilled_rental_cycles';
    }

    public function label(): string
    {
        return 'Períodos de locação encerrados sem faturamento';
    }

    public function permission(): string
    {
        return 'commercial.rentals.view';
    }

    public function supports(CapabilityScope $scope): bool
    {
        return ($scope->domain === CapabilityScope::DOMAIN_COMMERCIAL && in_array($scope->documentType, ['rental', null], true))
            || $scope->titleDirection === 'receivable'
            || $scope->agentKey === 'billing-cycles'
            || $scope->hasRecord('partner');
    }

    public function run(CapabilityScope $scope): ProbeResult
    {
        $query = $this->table('billing_cycles')
            ->join('commercial_documents', 'commercial_documents.id', '=', 'billing_cycles.commercial_document_id')
            ->whereNull('commercial_documents.deleted_at')
            ->where('commercial_documents.type', 'rental')
            ->whereNotIn('commercial_documents.status', ['cancelled'])
            ->where('billing_cycles.status', 'pending')
            ->where('billing_cycles.period_end', '<', $this->today())
            ->whereNotExists(fn ($sub) => $sub->selectRaw('1')
                ->from('financial_titles')
                ->whereColumn('financial_titles.billing_cycle_id', 'billing_cycles.id')
                ->whereNull('financial_titles.deleted_at'));

        $this->scopeBranches($query, 'commercial_documents.branch_id');

        if ($documentId = $scope->recordId('commercial_document')) {
            $query->where('commercial_documents.id', $documentId);
        }

        if ($partnerId = $scope->recordId('partner')) {
            $query->whereExists(fn ($sub) => $sub->selectRaw('1')
                ->from('commercial_document_parties')
                ->whereColumn('commercial_document_parties.commercial_document_id', 'commercial_documents.id')
                ->where('commercial_document_parties.partner_id', $partnerId));
        }

        $rows = (clone $query)
            ->select('commercial_documents.id', 'commercial_documents.number', 'billing_cycles.period_start', 'billing_cycles.period_end', 'billing_cycles.amount')
            ->orderBy('billing_cycles.period_end')
            ->limit(10)
            ->get();

        $count = (clone $query)->count();

        if ($count === 0) {
            return ProbeResult::clear($this, 'Nenhum período de locação encerrado ficou sem faturamento.');
        }

        $amount = (float) (clone $query)->sum('billing_cycles.amount');

        return ProbeResult::attention(
            $this,
            "{$count} período(s) de locação já encerrado(s) sem título gerado, somando {$this->money($amount)}.",
            $count,
            $rows->unique('id')->map(fn ($row) => [
                'entity_type' => 'commercial_document',
                'id' => $row->id,
                'label' => "Locação {$row->number}",
            ])->values()->all(),
            ['oldest_period_end' => $rows->first()?->period_end],
            $amount,
            ProbeResult::AMOUNT_RECOVERABLE,
        );
    }
}
