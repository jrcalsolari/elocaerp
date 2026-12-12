<?php

namespace App\Ai\Capabilities\Probes\Commercial;

use App\Ai\Capabilities\CapabilityScope;
use App\Ai\Capabilities\Probes\CapabilityProbe;
use App\Ai\Capabilities\Probes\ProbeResult;
use App\Ai\Capabilities\Probes\ScopesProbeQueries;
use App\Models\CommercialDocument;
use App\Services\Commercial\ContractPenaltyService;

/**
 * Cobranças previstas no contrato e ainda não feitas: atraso na devolução (dias × multa diária), rescisão
 * antecipada (percentual sobre o valor restante) e diferença de reajuste faturada pelo preço antigo. Valores calculados pelo ContractPenaltyService.
 */
class UnchargedContractPenaltiesProbe implements CapabilityProbe
{
    use ScopesProbeQueries;

    private const MAX_CANDIDATES = 300;

    public function __construct(private readonly ContractPenaltyService $penalties) {}

    public function key(): string
    {
        return 'commercial.uncharged_contract_penalties';
    }

    public function label(): string
    {
        return 'Multas e diferenças de reajuste não cobradas';
    }

    public function permission(): string
    {
        return 'commercial.rentals.view';
    }

    public function supports(CapabilityScope $scope): bool
    {
        return ($scope->domain === CapabilityScope::DOMAIN_COMMERCIAL && in_array($scope->documentType, ['rental', null], true))
            || $scope->titleDirection === 'receivable'
            || $scope->hasRecord('partner');
    }

    public function run(CapabilityScope $scope): ProbeResult
    {
        $today = $this->today();

        $ids = $this->table('commercial_documents')
            ->whereNull('deleted_at')
            ->where('type', 'rental')
            ->where(fn ($query) => $query
                ->where(fn ($late) => $late->where('late_return_daily_fee', '>', 0)->where('end_date', '<', $today)
                    ->whereExists(fn ($sub) => $sub->selectRaw('1')
                        ->from('commercial_documents as shipments')
                        ->whereColumn('shipments.origin_document_id', 'commercial_documents.id')
                        ->where('shipments.type', 'shipment')
                        ->whereNull('shipments.deleted_at')))
                ->orWhere(fn ($early) => $early->where('early_termination_penalty_percent', '>', 0)->whereNotNull('end_date')->whereIn('status', ['cancelled', 'completed']))
                ->orWhereNotNull('last_adjusted_at'))
            ->when($scope->recordId('commercial_document'), fn ($query, $id) => $query->where('id', $id))
            ->when($scope->recordId('partner'), fn ($query, $partnerId) => $query->whereExists(fn ($sub) => $sub->selectRaw('1')
                ->from('commercial_document_parties')
                ->whereColumn('commercial_document_parties.commercial_document_id', 'commercial_documents.id')
                ->where('commercial_document_parties.partner_id', $partnerId)))
            ->tap(fn ($query) => $this->scopeBranches($query, 'branch_id'))
            ->orderByDesc('end_date')
            ->limit(self::MAX_CANDIDATES)
            ->pluck('id');

        $pending = CommercialDocument::query()
            ->whereIn('id', $ids)
            ->get()
            ->flatMap(fn (CommercialDocument $rental) => array_filter([
                $this->penalties->lateReturn($rental),
                $this->penalties->earlyTermination($rental),
                $this->penalties->adjustmentDifference($rental),
            ], fn (?array $assessment) => $assessment !== null && $assessment['due'] > 0))
            ->sortByDesc('due')
            ->values();

        if ($pending->isEmpty()) {
            return ProbeResult::clear($this, 'Nenhuma multa ou diferença de reajuste pendente de cobrança.');
        }

        $amount = round((float) $pending->sum('due'), 2);
        $late = $pending->where('kind', 'late_return_penalty');
        $early = $pending->where('kind', 'early_termination_penalty');
        $differences = $pending->where('kind', 'adjustment_difference');
        $stillOut = $late->where('still_out', true)->count();

        $summary = "{$pending->count()} cobrança(s) contratual(is) pendente(s), somando {$this->money($amount)}"
            ." ({$late->count()} multa(s) por atraso na devolução, {$early->count()} rescisória(s), {$differences->count()} diferença(s) de reajuste).";

        if ($stillOut > 0) {
            $summary .= " Em {$stillOut} caso(s) o equipamento ainda está com o cliente e a multa continua crescendo.";
        }

        return ProbeResult::attention(
            $this,
            $summary,
            $pending->count(),
            $pending->take(10)->map(fn (array $assessment) => [
                'entity_type' => 'commercial_document',
                'id' => $assessment['rental_id'],
                'label' => "Locação {$assessment['number']} — ".match ($assessment['kind']) {
                    'late_return_penalty' => "{$assessment['days']} dia(s) de atraso",
                    'early_termination_penalty' => 'rescisão antecipada',
                    default => 'diferença de reajuste',
                }.': '.$this->money($assessment['due']),
            ])->all(),
            [
                'late_return' => $late->count(),
                'early_termination' => $early->count(),
                'adjustment_difference' => $differences->count(),
                'still_out' => $stillOut,
                'correction_tool' => 'ChargeContractPenaltyTool',
            ],
            $amount,
            ProbeResult::AMOUNT_RECOVERABLE,
        );
    }
}
