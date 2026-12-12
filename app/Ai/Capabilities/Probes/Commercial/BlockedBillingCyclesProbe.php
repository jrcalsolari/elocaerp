<?php

namespace App\Ai\Capabilities\Probes\Commercial;

use App\Ai\Capabilities\CapabilityScope;
use App\Ai\Capabilities\Probes\CapabilityProbe;
use App\Ai\Capabilities\Probes\ProbeResult;
use App\Ai\Capabilities\Probes\ScopesProbeQueries;

/**
 * Ciclos de faturamento já vencidos que não podem ser faturados: a locação ainda aguarda aprovação
 * (dinheiro travado) ou foi encerrada/cancelada com o ciclo pendente (sobra a cancelar).
 * Mesmas regras de BillingCycleBillability, que a tela de Faturamento usa.
 */
class BlockedBillingCyclesProbe implements CapabilityProbe
{
    use ScopesProbeQueries;

    private const AWAITING_APPROVAL = ['draft', 'negotiation', 'pending'];

    private const CLOSED = ['completed', 'cancelled'];

    public function key(): string
    {
        return 'commercial.blocked_billing_cycles';
    }

    public function label(): string
    {
        return 'Ciclos vencidos que não podem ser faturados';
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
        $query = $this->table('billing_cycles')
            ->join('commercial_documents', 'commercial_documents.id', '=', 'billing_cycles.commercial_document_id')
            ->whereNull('commercial_documents.deleted_at')
            ->where('commercial_documents.type', 'rental')
            ->whereIn('commercial_documents.status', [...self::AWAITING_APPROVAL, ...self::CLOSED])
            ->where('billing_cycles.status', 'pending')
            ->where('billing_cycles.due_date', '<=', $this->today());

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

        $count = (clone $query)->count();

        if ($count === 0) {
            return ProbeResult::clear($this, 'Nenhum ciclo vencido está travado por situação da locação.');
        }

        $awaiting = (clone $query)->whereIn('commercial_documents.status', self::AWAITING_APPROVAL);
        $awaitingCount = (clone $awaiting)->count();
        $awaitingAmount = (float) (clone $awaiting)->sum('billing_cycles.amount');
        $closedCount = $count - $awaitingCount;

        $rows = (clone $query)
            ->select('commercial_documents.id', 'commercial_documents.number', 'commercial_documents.status', 'billing_cycles.id as cycle_id', 'billing_cycles.cycle_number')
            ->orderBy('billing_cycles.due_date')
            ->limit(10)
            ->get();

        $parts = array_filter([
            $awaitingCount > 0 ? "{$awaitingCount} de locação(ões) ainda aguardando aprovação ({$this->money($awaitingAmount)} sem poder faturar)" : null,
            $closedCount > 0 ? "{$closedCount} de locação(ões) encerrada(s) ou cancelada(s) com o ciclo ainda pendente" : null,
        ]);

        return ProbeResult::attention(
            $this,
            "{$count} ciclo(s) vencido(s) travado(s): ".implode('; ', $parts).'.',
            $count,
            $rows->map(fn ($row) => [
                'entity_type' => 'billing_cycle',
                'id' => $row->cycle_id,
                'label' => "Ciclo {$row->cycle_number} da locação {$row->number}",
            ])->values()->all(),
            ['awaiting_approval' => $awaitingCount, 'closed_with_pending_cycle' => $closedCount],
            $awaitingAmount > 0 ? $awaitingAmount : null,
            $awaitingAmount > 0 ? ProbeResult::AMOUNT_RECOVERABLE : null,
        );
    }
}
