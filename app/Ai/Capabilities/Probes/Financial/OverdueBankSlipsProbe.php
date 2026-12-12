<?php

namespace App\Ai\Capabilities\Probes\Financial;

use App\Ai\Capabilities\CapabilityScope;
use App\Ai\Capabilities\Probes\CapabilityProbe;
use App\Ai\Capabilities\Probes\ProbeResult;
use App\Ai\Capabilities\Probes\ScopesProbeQueries;
use Illuminate\Support\Facades\DB;

/**
 * Boletos registrados no banco cujo título já venceu e segue em aberto (cobrança parada).
 * Sem valor no painel de dinheiro: o mesmo saldo já é contado em "títulos vencidos".
 */
class OverdueBankSlipsProbe implements CapabilityProbe
{
    use ScopesProbeQueries;

    public function key(): string
    {
        return 'financial.overdue_bank_slips';
    }

    public function label(): string
    {
        return 'Boletos vencidos sem pagamento';
    }

    public function permission(): string
    {
        return 'financial.boletos.view';
    }

    public function supports(CapabilityScope $scope): bool
    {
        return $scope->agentKey === 'bank-slips' || ($scope->titleDirection === 'receivable' && $scope->hasRecord('financial_title'));
    }

    public function run(CapabilityScope $scope): ProbeResult
    {
        $query = $this->table('bank_slips')
            ->join('financial_titles', 'financial_titles.id', '=', 'bank_slips.financial_title_id')
            ->whereNull('financial_titles.deleted_at')
            ->where('bank_slips.is_current', true)
            ->whereIn('bank_slips.status', ['remitted', 'registered'])
            ->whereIn('financial_titles.status', ['open', 'partial'])
            ->where('financial_titles.due_date', '<', $this->today());

        if ($titleId = $scope->recordId('financial_title')) {
            $query->where('financial_titles.id', $titleId);
        }

        $count = (clone $query)->count();

        if ($count === 0) {
            return ProbeResult::clear($this, 'Nenhum boleto registrado está vencido com o título em aberto.');
        }

        $balance = (float) (clone $query)->sum(DB::raw('financial_titles.amount - financial_titles.paid_amount'));
        $rows = (clone $query)
            ->orderBy('financial_titles.due_date')
            ->limit(10)
            ->get(['financial_titles.id', 'financial_titles.description', 'financial_titles.due_date', 'bank_slips.our_number']);

        return ProbeResult::attention(
            $this,
            "{$count} boleto(s) vencido(s) sem pagamento, saldo de {$this->money($balance)} (o mesmo saldo dos títulos vencidos).",
            $count,
            $rows->map(fn ($row) => [
                'entity_type' => 'financial_title',
                'id' => $row->id,
                'label' => ($row->description ?: 'Título').' · boleto '.($row->our_number ?: 's/ nosso número'),
            ])->all(),
            ['open_balance' => round($balance, 2), 'oldest_due_date' => $rows->first()?->due_date],
        );
    }
}
