<?php

namespace App\Ai\Capabilities\Simulations\Definitions;

use App\Ai\Capabilities\CapabilityScope;
use App\Ai\Capabilities\Simulations\DecisionSimulation;
use App\Ai\Capabilities\Simulations\SimulationSpec;
use Illuminate\Support\Facades\DB;

/**
 * Renegociar o saldo do título aberto (ou dos vencidos do parceiro aberto) em parcelas com juros (Price).
 */
class TitleRenegotiationSimulation implements DecisionSimulation
{
    public function key(): string
    {
        return 'title_renegotiation';
    }

    public function label(): string
    {
        return 'Renegociar dívida';
    }

    public function description(): string
    {
        return 'Simule entrada, número de parcelas e juros para renegociar o saldo em aberto.';
    }

    public function permission(): string
    {
        return 'financial.titles.view';
    }

    public function isApplicable(CapabilityScope $scope): bool
    {
        return $scope->hasRecord('financial_title') || $scope->hasRecord('partner');
    }

    public function build(CapabilityScope $scope): ?SimulationSpec
    {
        $query = DB::table('financial_titles')
            ->whereNull('deleted_at')
            ->whereIn('status', ['open', 'partial']);

        if ($titleId = $scope->recordId('financial_title')) {
            $query->where('id', $titleId);
        } else {
            $query->where('partner_id', $scope->recordId('partner'))
                ->where('type', 'receivable')
                ->where('due_date', '<', now()->toDateString());
        }

        $balance = (float) $query->sum(DB::raw('amount - paid_amount'));

        if ($balance <= 0) {
            return null;
        }

        $financed = 'balance * (1 - entry_percent / 100)';
        $rate = 'monthly_interest / 100';
        $installment = "if({$rate} == 0, {$financed} / installments, {$financed} * {$rate} / (1 - pow(1 + {$rate}, -installments)))";

        return new SimulationSpec(
            key: $this->key(),
            title: $titleId ? 'Renegociação do título' : 'Renegociação dos vencidos do cliente',
            baseline: ['balance' => round($balance, 2)],
            baselineLabels: ['balance' => 'Saldo em aberto'],
            inputs: [
                SimulationSpec::input('entry_percent', 'Entrada (%)', 'percent', 0, 100, 5, 20),
                SimulationSpec::input('installments', 'Parcelas', 'integer', 1, 24, 1, 6),
                SimulationSpec::input('monthly_interest', 'Juros (% ao mês)', 'percent', 0, 10, 0.1, 1),
            ],
            outputs: [
                SimulationSpec::output('entry', 'Entrada', 'currency', null, 'balance * entry_percent / 100'),
                SimulationSpec::output('installment', 'Valor da parcela', 'currency', null, $installment, 'lower'),
                SimulationSpec::output('total_paid', 'Total a receber', 'currency', 'balance', "balance * entry_percent / 100 + ({$installment}) * installments"),
                SimulationSpec::output('interest_gain', 'Juros da renegociação', 'currency', null, "balance * entry_percent / 100 + ({$installment}) * installments - balance"),
            ],
            premises: ['Parcelas iguais pela tabela Price sobre o saldo após a entrada.', 'Não inclui multa nem juros de atraso já incorridos.'],
            records: $titleId ? [['entity_type' => 'financial_title', 'id' => $titleId]] : [['entity_type' => 'partner', 'id' => (string) $scope->recordId('partner')]],
        );
    }
}
