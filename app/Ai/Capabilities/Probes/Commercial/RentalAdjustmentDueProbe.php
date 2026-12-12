<?php

namespace App\Ai\Capabilities\Probes\Commercial;

use App\Ai\Capabilities\CapabilityScope;
use App\Ai\Capabilities\Probes\CapabilityProbe;
use App\Ai\Capabilities\Probes\ProbeResult;
use App\Ai\Capabilities\Probes\ScopesProbeQueries;
use App\Enums\ContractAdjustmentIndex;
use App\Models\CommercialDocument;
use App\Services\Commercial\RentalAdjustmentService;

/**
 * Locações com reajuste contratual vencido e não aplicado. O valor só é somado quando o reajuste é fixo
 * (percentual do contrato); para IPCA/IGP-M/INPC o sistema não tem a série do índice e só conta os contratos.
 */
class RentalAdjustmentDueProbe implements CapabilityProbe
{
    use ScopesProbeQueries;

    private const MAX_CANDIDATES = 500;

    public function __construct(private readonly RentalAdjustmentService $adjustments) {}

    public function key(): string
    {
        return 'commercial.rental_adjustment_due';
    }

    public function label(): string
    {
        return 'Reajustes contratuais vencidos e não aplicados';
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
        $ids = $this->table('commercial_documents')
            ->whereNull('deleted_at')
            ->where('type', 'rental')
            ->whereNotNull('adjustment_index')
            ->whereIn('status', array_map(fn ($status) => $status->value, RentalAdjustmentService::IN_FORCE_STATUSES))
            ->when($scope->recordId('commercial_document'), fn ($query, $id) => $query->where('id', $id))
            ->when($scope->recordId('partner'), fn ($query, $partnerId) => $query->whereExists(fn ($sub) => $sub->selectRaw('1')
                ->from('commercial_document_parties')
                ->whereColumn('commercial_document_parties.commercial_document_id', 'commercial_documents.id')
                ->where('commercial_document_parties.partner_id', $partnerId)))
            ->tap(fn ($query) => $this->scopeBranches($query, 'branch_id'))
            ->orderByRaw('COALESCE(last_adjusted_at, adjustment_base_date, start_date) asc')
            ->limit(self::MAX_CANDIDATES)
            ->pluck('id');

        $due = CommercialDocument::query()
            ->whereIn('id', $ids)
            ->get()
            ->filter(fn (CommercialDocument $rental) => $this->adjustments->isDue($rental))
            ->sortBy(fn (CommercialDocument $rental) => $this->adjustments->nextAdjustmentDate($rental))
            ->values();

        if ($due->isEmpty()) {
            return ProbeResult::clear($this, 'Nenhuma locação com reajuste contratual vencido.');
        }

        $fixed = $due->filter(fn (CommercialDocument $rental) => ContractAdjustmentIndex::tryFrom((string) $rental->adjustment_index) === ContractAdjustmentIndex::Fixed && $rental->adjustment_percent !== null);
        $increase = round($fixed->sum(fn (CommercialDocument $rental) => round((float) $rental->total * (float) $rental->adjustment_percent / 100, 2)), 2);
        $difference = round($fixed->sum(fn (CommercialDocument $rental) => $this->adjustments->underbilled($rental, (float) $rental->adjustment_percent)['difference']), 2);
        $indexed = $due->count() - $fixed->count();

        $summary = "{$due->count()} locação(ões) com reajuste vencido e não aplicado.";

        if ($fixed->isNotEmpty()) {
            $summary .= " Nas {$fixed->count()} de reajuste fixo, o valor recorrente sobe {$this->money($increase)} por período de faturamento";
            $summary .= $difference > 0
                ? " e já foram faturados {$this->money($difference)} a menos desde a data do reajuste."
                : '.';
        }

        if ($indexed > 0) {
            $summary .= " {$indexed} usa(m) índice (IPCA/IGP-M/INPC): o percentual oficial precisa ser informado para calcular.";
        }

        return ProbeResult::attention(
            $this,
            $summary,
            $due->count(),
            $due->take(10)->map(fn (CommercialDocument $rental) => [
                'entity_type' => 'commercial_document',
                'id' => $rental->id,
                'label' => "Locação {$rental->number} — reajuste desde ".$this->adjustments->nextAdjustmentDate($rental)->format('d/m/Y'),
            ])->all(),
            [
                'fixed_contracts' => $fixed->count(),
                'indexed_contracts' => $indexed,
                'recurring_increase_per_period' => $fixed->isNotEmpty() ? $increase : null,
                'amount_meaning' => 'diferença já faturada pelo preço antigo desde a data do reajuste (contratos de reajuste fixo)',
                'correction_tool' => 'ApplyRentalAdjustmentTool',
            ],
            $difference > 0 ? $difference : null,
            $difference > 0 ? ProbeResult::AMOUNT_RECOVERABLE : null,
            ['O aumento por período passa a valer só depois de aplicar o reajuste; a diferença já faturada é cobrada depois de aplicá-lo (cobrança "Diferença de reajuste").'],
        );
    }
}
