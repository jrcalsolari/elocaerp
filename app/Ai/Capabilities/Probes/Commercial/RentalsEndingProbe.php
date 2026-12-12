<?php

namespace App\Ai\Capabilities\Probes\Commercial;

use App\Ai\Capabilities\CapabilityScope;
use App\Ai\Capabilities\Probes\CapabilityProbe;
use App\Ai\Capabilities\Probes\ProbeResult;
use App\Ai\Capabilities\Probes\ScopesProbeQueries;

/**
 * Locações ativas perto do fim (oportunidade de renovação) ou com fim vencido e ainda ativas (devolução/cobrança pendente).
 */
class RentalsEndingProbe implements CapabilityProbe
{
    use ScopesProbeQueries;

    public function key(): string
    {
        return 'commercial.rentals_ending';
    }

    public function label(): string
    {
        return 'Locações vencidas ou perto do fim (renovação)';
    }

    public function permission(): string
    {
        return 'commercial.rentals.view';
    }

    public function supports(CapabilityScope $scope): bool
    {
        return ($scope->domain === CapabilityScope::DOMAIN_COMMERCIAL && in_array($scope->documentType, ['rental', null], true))
            || $scope->agentKey === 'billing-cycles'
            || $scope->hasRecord('partner');
    }

    public function run(CapabilityScope $scope): ProbeResult
    {
        $days = (int) config('ai_capabilities.rental_ending_days', 15);

        $base = $this->table('commercial_documents')
            ->whereNull('deleted_at')
            ->where('type', 'rental')
            ->where('status', 'active')
            ->whereNotNull('end_date');

        $this->scopeBranches($base, 'branch_id');

        if ($documentId = $scope->recordId('commercial_document')) {
            $base->where('id', $documentId);
        }

        if ($partnerId = $scope->recordId('partner')) {
            $base->whereExists(fn ($sub) => $sub->selectRaw('1')
                ->from('commercial_document_parties')
                ->whereColumn('commercial_document_parties.commercial_document_id', 'commercial_documents.id')
                ->where('commercial_document_parties.partner_id', $partnerId));
        }

        $overdue = (clone $base)->where('end_date', '<', $this->today());
        $ending = (clone $base)->whereBetween('end_date', [$this->today(), now()->addDays($days)->toDateString()]);

        $overdueCount = (clone $overdue)->count();
        $endingCount = (clone $ending)->count();

        if ($overdueCount === 0 && $endingCount === 0) {
            return ProbeResult::clear($this, "Nenhuma locação ativa vencida ou terminando nos próximos {$days} dias.");
        }

        $rows = (clone $base)
            ->where('end_date', '<=', now()->addDays($days)->toDateString())
            ->orderBy('end_date')
            ->limit(10)
            ->get(['id', 'number', 'end_date', 'total']);

        $parts = [];

        if ($overdueCount > 0) {
            $parts[] = "{$overdueCount} locação(ões) com fim vencido ainda ativa(s)";
        }

        if ($endingCount > 0) {
            $parts[] = "{$endingCount} terminando em até {$days} dias";
        }

        $renewalValue = (float) (clone $ending)->sum('total');

        return ProbeResult::attention(
            $this,
            ucfirst(implode(' e ', $parts)).'.',
            $overdueCount + $endingCount,
            $rows->map(fn ($row) => [
                'entity_type' => 'commercial_document',
                'id' => $row->id,
                'label' => "Locação {$row->number} (fim {$row->end_date})",
            ])->all(),
            ['overdue_active' => $overdueCount, 'ending_soon' => $endingCount, 'window_days' => $days],
            $renewalValue > 0 ? $renewalValue : null,
            ProbeResult::AMOUNT_COMMERCIAL_OPPORTUNITY,
            ['Valor de renovação estimado pelo total atual dos contratos que terminam no período.'],
        );
    }
}
