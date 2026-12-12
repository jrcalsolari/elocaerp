<?php

namespace App\Ai\Capabilities\Probes\Field;

use App\Ai\Capabilities\CapabilityScope;
use App\Ai\Capabilities\Probes\CapabilityProbe;
use App\Ai\Capabilities\Probes\ProbeResult;
use App\Ai\Capabilities\Probes\ScopesProbeQueries;

/**
 * Despesas de campo enviadas pelos técnicos e ainda sem decisão de aprovação.
 * O total é custo a reembolsar, não receita: fica nos fatos, fora do painel de dinheiro.
 */
class PendingFieldExpensesProbe implements CapabilityProbe
{
    use ScopesProbeQueries;

    public function key(): string
    {
        return 'field.pending_expenses';
    }

    public function label(): string
    {
        return 'Despesas de campo aguardando aprovação';
    }

    public function permission(): string
    {
        return 'field.expenses.view';
    }

    public function supports(CapabilityScope $scope): bool
    {
        return $scope->domain === CapabilityScope::DOMAIN_FIELD;
    }

    public function run(CapabilityScope $scope): ProbeResult
    {
        $query = $this->table('field_expenses')->where('field_expenses.status', 'submitted');

        if ($visitId = $scope->recordId('field_visit')) {
            $query->where('field_expenses.field_visit_id', $visitId);
        }

        if ($expenseId = $scope->recordId('field_expense')) {
            $query->where('field_expenses.id', $expenseId);
        }

        $count = (clone $query)->count();

        if ($count === 0) {
            return ProbeResult::clear($this, 'Nenhuma despesa de campo aguardando aprovação.');
        }

        $total = (float) (clone $query)->sum('field_expenses.amount');
        $rows = (clone $query)->orderBy('field_expenses.created_at')->limit(10)
            ->get(['field_expenses.id', 'field_expenses.description', 'field_expenses.amount', 'field_expenses.created_at']);

        return ProbeResult::attention(
            $this,
            "{$count} despesa(s) de campo enviada(s) aguardando aprovação, somando {$this->money($total)}.",
            $count,
            $rows->map(fn ($row) => [
                'entity_type' => 'field_expense',
                'id' => $row->id,
                'label' => ($row->description ?: 'Despesa').' · '.$this->money($row->amount),
            ])->all(),
            ['total_pending' => round($total, 2), 'oldest_submitted_at' => $rows->first()?->created_at],
        );
    }
}
