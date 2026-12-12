<?php

namespace App\Ai\Capabilities\Probes\Commercial;

use App\Ai\Capabilities\CapabilityScope;
use App\Ai\Capabilities\Probes\CapabilityProbe;
use App\Ai\Capabilities\Probes\ProbeResult;
use App\Ai\Capabilities\Probes\ScopesProbeQueries;

/**
 * Orçamentos/propostas em aberto há muito tempo ou com validade vencida — vendas esquecidas.
 */
class StaleQuotationsProbe implements CapabilityProbe
{
    use ScopesProbeQueries;

    public function key(): string
    {
        return 'commercial.stale_quotations';
    }

    public function label(): string
    {
        return 'Orçamentos parados ou com validade vencida';
    }

    public function permission(): string
    {
        return 'commercial.quotations.view';
    }

    public function supports(CapabilityScope $scope): bool
    {
        return ($scope->domain === CapabilityScope::DOMAIN_COMMERCIAL && in_array($scope->documentType, ['quotation', null], true) && ! $scope->hasRecord())
            || $scope->hasRecord('partner');
    }

    public function run(CapabilityScope $scope): ProbeResult
    {
        $days = (int) config('ai_capabilities.stale_quotation_days', 15);
        $limitDate = now()->subDays($days)->toDateString();

        $query = $this->table('commercial_documents')
            ->whereNull('deleted_at')
            ->whereIn('type', ['quotation', 'proposal'])
            ->whereIn('status', ['draft', 'pending'])
            ->where('total', '>', 0)
            ->where(fn ($inner) => $inner
                ->where('valid_until', '<', $this->today())
                ->orWhereRaw('COALESCE(issue_date, DATE(created_at)) < ?', [$limitDate]));

        $this->scopeBranches($query, 'branch_id');

        if ($partnerId = $scope->recordId('partner')) {
            $query->whereExists(fn ($sub) => $sub->selectRaw('1')
                ->from('commercial_document_parties')
                ->whereColumn('commercial_document_parties.commercial_document_id', 'commercial_documents.id')
                ->where('commercial_document_parties.partner_id', $partnerId));
        }

        $count = (clone $query)->count();

        if ($count === 0) {
            return ProbeResult::clear($this, "Nenhum orçamento em aberto há mais de {$days} dias ou com validade vencida.");
        }

        $amount = (float) (clone $query)->sum('total');
        $rows = (clone $query)->orderByDesc('total')->limit(10)->get(['id', 'number', 'total']);

        return ProbeResult::attention(
            $this,
            "{$count} orçamento(s) sem andamento há mais de {$days} dias ou vencidos, somando {$this->money($amount)} em propostas.",
            $count,
            $rows->map(fn ($row) => [
                'entity_type' => 'commercial_document',
                'id' => $row->id,
                'label' => "Orçamento {$row->number}",
            ])->all(),
            ['threshold_days' => $days],
            $amount,
            ProbeResult::AMOUNT_COMMERCIAL_OPPORTUNITY,
            ['Valor = total das propostas em aberto; não é receita garantida.'],
        );
    }
}
