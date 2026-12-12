<?php

namespace App\Ai\Capabilities\Simulations\Definitions;

use App\Ai\Capabilities\CapabilityScope;
use App\Ai\Capabilities\Simulations\DecisionSimulation;
use App\Ai\Capabilities\Simulations\SimulationCatalog;
use App\Ai\Capabilities\Simulations\SimulationSpec;
use App\Models\CommercialDocument;
use App\Services\Commercial\RentalCancellationAssessor;
use Illuminate\Support\Facades\DB;

/**
 * Cancelar a locação aberta: receita futura que deixa de entrar (ciclos ainda não faturados),
 * com multa rescisória opcional e o que já foi recebido. Usa o avaliador real de cancelamento para bloqueios.
 */
class RentalCancellationSimulation implements DecisionSimulation
{
    public function __construct(private readonly RentalCancellationAssessor $assessor) {}

    public function key(): string
    {
        return 'rental_cancellation';
    }

    public function label(): string
    {
        return 'Cancelar locação';
    }

    public function description(): string
    {
        return 'Veja a receita futura que deixa de entrar e o efeito de cobrar uma multa rescisória.';
    }

    public function permission(): string
    {
        return 'commercial.rentals.view';
    }

    public function isApplicable(CapabilityScope $scope): bool
    {
        return $scope->hasRecord('commercial_document') && in_array($scope->documentType, ['rental', null], true);
    }

    public function build(CapabilityScope $scope): ?SimulationSpec
    {
        $rental = CommercialDocument::query()
            ->where('type', 'rental')
            ->whereKey($scope->recordId('commercial_document'))
            ->whereNotIn('status', SimulationCatalog::CLOSED_DOCUMENT_STATUSES)
            ->first();

        if ($rental === null) {
            return null;
        }

        $cycles = DB::table('billing_cycles')
            ->where('commercial_document_id', $rental->id)
            ->whereNotExists(fn ($sub) => $sub->selectRaw('1')
                ->from('financial_titles')
                ->whereColumn('financial_titles.billing_cycle_id', 'billing_cycles.id')
                ->whereNull('financial_titles.deleted_at'))
            ->where('period_start', '>', now()->toDateString())
            ->selectRaw('COUNT(*) as cycles, COALESCE(SUM(amount), 0) as amount')
            ->first();

        $received = (float) DB::table('financial_titles')
            ->where('commercial_document_id', $rental->id)
            ->where('type', 'receivable')
            ->whereNull('deleted_at')
            ->sum('paid_amount');

        $futureRevenue = (float) ($cycles->amount ?? 0);

        if ($futureRevenue <= 0 && (float) $rental->total <= 0) {
            return null;
        }

        $assessment = $this->assessor->assess($rental);
        $premises = [
            "Receita futura = {$cycles->cycles} ciclo(s) de faturamento com início após hoje e ainda sem título.",
            'Multa rescisória é hipotética: o contrato não tem cláusula de multa cadastrada no sistema; confirme no contrato assinado.',
            'Não considera custo de retirada nem a chance de relocar o equipamento.',
        ];

        if ($assessment['block_reason']) {
            $premises[] = 'Bloqueio atual para cancelar: '.$assessment['block_reason'];
        }

        if ($assessment['open_titles_count'] > 0) {
            $premises[] = "{$assessment['open_titles_count']} título(s) em aberto deste contrato precisariam ser tratados no cancelamento.";
        }

        return new SimulationSpec(
            key: $this->key(),
            title: "Cancelamento — Locação {$rental->number}",
            baseline: ['future_revenue' => round($futureRevenue, 4), 'contract_total' => (float) $rental->total, 'received' => round($received, 4)],
            baselineLabels: ['future_revenue' => 'Receita futura ainda não faturada', 'contract_total' => 'Valor do contrato', 'received' => 'Já recebido deste contrato'],
            inputs: [
                SimulationSpec::input('fine_percent', 'Multa rescisória sobre a receita futura (%)', 'percent', 0, 100, 1, 0),
            ],
            outputs: [
                SimulationSpec::output('lost_revenue', 'Receita que deixa de entrar', 'currency', null, 'future_revenue * (1 - fine_percent / 100)', 'lower'),
                SimulationSpec::output('fine_amount', 'Multa a cobrar', 'currency', null, 'future_revenue * fine_percent / 100'),
                SimulationSpec::output('contract_result', 'Resultado final do contrato', 'currency', 'contract_total', 'contract_total - future_revenue * (1 - fine_percent / 100)'),
            ],
            premises: $premises,
            records: [['entity_type' => 'commercial_document', 'id' => $rental->id]],
        );
    }
}
