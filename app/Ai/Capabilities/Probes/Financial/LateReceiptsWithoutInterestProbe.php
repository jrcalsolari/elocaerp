<?php

namespace App\Ai\Capabilities\Probes\Financial;

use App\Ai\Capabilities\CapabilityScope;
use App\Ai\Capabilities\Probes\CapabilityProbe;
use App\Ai\Capabilities\Probes\ProbeResult;
use App\Ai\Capabilities\Probes\ScopesProbeQueries;

/**
 * Recebimentos pagos com atraso sem juros/multa registrados (últimos 90 dias).
 */
class LateReceiptsWithoutInterestProbe implements CapabilityProbe
{
    use ScopesProbeQueries;

    public function key(): string
    {
        return 'financial.late_receipts_without_interest';
    }

    public function label(): string
    {
        return 'Recebimentos em atraso sem juros ou multa';
    }

    public function permission(): string
    {
        return 'financial.titles.view';
    }

    public function supports(CapabilityScope $scope): bool
    {
        return in_array($scope->titleDirection, ['receivable', null], true)
            && in_array($scope->domain, [CapabilityScope::DOMAIN_FINANCIAL, CapabilityScope::DOMAIN_PARTNERS], true);
    }

    public function run(CapabilityScope $scope): ProbeResult
    {
        $query = $this->table('financial_titles')
            ->join('financial_settlements', 'financial_settlements.financial_title_id', '=', 'financial_titles.id')
            ->whereNull('financial_titles.deleted_at')
            ->where('financial_titles.type', 'receivable')
            ->where('financial_titles.interest_amount', '<=', 0)
            ->whereRaw('DATE(financial_settlements.settled_at) > financial_titles.due_date')
            ->where('financial_settlements.settled_at', '>=', now()->subDays(90)->toDateString());

        if ($partnerId = $scope->recordId('partner')) {
            $query->where('financial_titles.partner_id', $partnerId);
        }

        $titles = (clone $query)
            ->select('financial_titles.id', 'financial_titles.description', 'financial_titles.amount', 'financial_titles.due_date')
            ->selectRaw('MAX(financial_settlements.settled_at) AS settled_at')
            ->groupBy('financial_titles.id', 'financial_titles.description', 'financial_titles.amount', 'financial_titles.due_date')
            ->limit(200)
            ->get();

        if ($titles->isEmpty()) {
            return ProbeResult::clear($this, 'Nenhum recebimento com atraso sem juros nos últimos 90 dias.');
        }

        $monthlyInterest = (float) config('ai_capabilities.late_interest_monthly_percent', 1);
        $fine = (float) config('ai_capabilities.late_fine_percent', 2);
        $estimate = $titles->sum(function ($row) use ($monthlyInterest, $fine) {
            $daysLate = max(0, (int) floor((strtotime((string) $row->settled_at) - strtotime((string) $row->due_date)) / 86400));

            return (float) $row->amount * ($fine / 100 + $monthlyInterest / 100 * $daysLate / 30);
        });

        return ProbeResult::attention(
            $this,
            "{$titles->count()} recebimento(s) pago(s) com atraso nos últimos 90 dias sem juros ou multa registrados.",
            $titles->count(),
            $titles->take(10)->map(fn ($row) => [
                'entity_type' => 'financial_title',
                'id' => $row->id,
                'label' => $row->description ?: "Título vencido em {$row->due_date}",
            ])->all(),
            ['monthly_interest_percent' => $monthlyInterest, 'fine_percent' => $fine],
            $estimate,
            ProbeResult::AMOUNT_ESTIMATE,
            ["Estimativa com multa de {$fine}% e juros de {$monthlyInterest}% ao mês (referência configurável) — confirme as regras do contrato antes de cobrar."],
        );
    }
}
