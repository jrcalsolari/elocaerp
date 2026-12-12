<?php

namespace App\Ai\Capabilities\Simulations\Definitions;

use App\Ai\Capabilities\CapabilityScope;
use App\Ai\Capabilities\Simulations\DecisionSimulation;
use App\Ai\Capabilities\Simulations\SimulationSpec;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Antecipar recebíveis (título aberto ou carteira a vencer em 90 dias) com taxa de desconto mensal.
 */
class ReceivableAnticipationSimulation implements DecisionSimulation
{
    public function key(): string
    {
        return 'receivable_anticipation';
    }

    public function label(): string
    {
        return 'Antecipar recebimento';
    }

    public function description(): string
    {
        return 'Compare quanto entra hoje antecipando os recebíveis e quanto custa a taxa.';
    }

    public function permission(): string
    {
        return 'financial.titles.view';
    }

    public function isApplicable(CapabilityScope $scope): bool
    {
        return $scope->titleDirection === 'receivable';
    }

    public function build(CapabilityScope $scope): ?SimulationSpec
    {
        $query = DB::table('financial_titles')
            ->whereNull('deleted_at')
            ->where('type', 'receivable')
            ->whereIn('status', ['open', 'partial'])
            ->where('due_date', '>=', now()->toDateString());

        $titleId = $scope->recordId('financial_title');

        if ($titleId) {
            $query->where('id', $titleId);
        } else {
            $query->where('due_date', '<=', now()->addDays(90)->toDateString());
        }

        $titles = $query->get(['id', 'amount', 'paid_amount', 'due_date']);
        $balance = (float) $titles->sum(fn ($row) => (float) $row->amount - (float) $row->paid_amount);

        if ($balance <= 0) {
            return null;
        }

        $weightedDays = $titles->sum(fn ($row) => ((float) $row->amount - (float) $row->paid_amount)
            * max(0, now()->startOfDay()->diffInDays(Carbon::parse($row->due_date), false))) / $balance;

        return new SimulationSpec(
            key: $this->key(),
            title: $titleId ? 'Antecipação do título' : 'Antecipação da carteira (próximos 90 dias)',
            baseline: ['balance' => round($balance, 2), 'average_days' => round($weightedDays, 1)],
            baselineLabels: ['balance' => 'Saldo a receber', 'average_days' => 'Prazo médio até o vencimento (dias)'],
            inputs: [SimulationSpec::input('monthly_rate', 'Taxa de antecipação (% ao mês)', 'percent', 0, 10, 0.1, 2)],
            outputs: [
                SimulationSpec::output('cost', 'Custo da antecipação', 'currency', null, 'balance * monthly_rate / 100 * average_days / 30', 'lower'),
                SimulationSpec::output('net', 'Valor líquido recebido hoje', 'currency', 'balance', 'balance - balance * monthly_rate / 100 * average_days / 30'),
                SimulationSpec::output('cost_percent', 'Custo sobre o saldo', 'percent', null, 'monthly_rate * average_days / 30', 'lower'),
            ],
            premises: [
                'Desconto simples: taxa mensal × prazo médio ponderado ÷ 30.',
                'Títulos vencidos ficam de fora; tarifas fixas do banco não estão incluídas.',
            ],
            records: $titleId ? [['entity_type' => 'financial_title', 'id' => $titleId]] : [],
        );
    }
}
