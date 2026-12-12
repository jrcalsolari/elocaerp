<?php

namespace App\Ai\Capabilities\Probes\Financial;

use App\Ai\Capabilities\CapabilityScope;
use App\Ai\Capabilities\Probes\CapabilityProbe;
use App\Ai\Capabilities\Probes\ProbeResult;
use App\Ai\Capabilities\Probes\ScopesProbeQueries;
use Illuminate\Support\Facades\DB;

/**
 * Títulos vencidos em aberto, com aging (1–30, 31–60, 61–90, 90+ dias).
 */
class OverdueTitlesProbe implements CapabilityProbe
{
    use ScopesProbeQueries;

    public function key(): string
    {
        return 'financial.overdue_titles';
    }

    public function label(): string
    {
        return 'Títulos vencidos e envelhecimento (aging)';
    }

    public function permission(): string
    {
        return 'financial.titles.view';
    }

    public function supports(CapabilityScope $scope): bool
    {
        return ($scope->domain === CapabilityScope::DOMAIN_FINANCIAL && ! $scope->hasRecord('commercial_document'))
            || ($scope->domain === CapabilityScope::DOMAIN_COMMERCIAL && ! $scope->hasRecord());
    }

    public function run(CapabilityScope $scope): ProbeResult
    {
        $direction = $scope->titleDirection ?? 'receivable';
        $directionLabel = $direction === 'payable' ? 'a pagar' : 'a receber';

        $query = $this->table('financial_titles')
            ->whereNull('deleted_at')
            ->where('type', $direction)
            ->whereIn('status', ['open', 'partial'])
            ->where('due_date', '<', $this->today());

        if ($titleId = $scope->recordId('financial_title')) {
            $query->where('id', $titleId);
        }

        $count = (clone $query)->count();

        if ($count === 0) {
            return ProbeResult::clear($this, "Nenhum título {$directionLabel} vencido.");
        }

        $balance = (float) (clone $query)->sum(DB::raw('amount - paid_amount'));
        $boundary30 = now()->subDays(30)->toDateString();
        $boundary60 = now()->subDays(60)->toDateString();
        $boundary90 = now()->subDays(90)->toDateString();
        $aging = (clone $query)
            ->selectRaw('SUM(CASE WHEN due_date >= ? THEN amount - paid_amount ELSE 0 END) AS d30', [$boundary30])
            ->selectRaw('SUM(CASE WHEN due_date < ? AND due_date >= ? THEN amount - paid_amount ELSE 0 END) AS d60', [$boundary30, $boundary60])
            ->selectRaw('SUM(CASE WHEN due_date < ? AND due_date >= ? THEN amount - paid_amount ELSE 0 END) AS d90', [$boundary60, $boundary90])
            ->selectRaw('SUM(CASE WHEN due_date < ? THEN amount - paid_amount ELSE 0 END) AS d90plus', [$boundary90])
            ->first();
        $rows = (clone $query)->orderBy('due_date')->limit(10)->get(['id', 'description', 'due_date']);

        return ProbeResult::attention(
            $this,
            "{$count} título(s) {$directionLabel} vencido(s), saldo de {$this->money($balance)}.",
            $count,
            $rows->map(fn ($row) => [
                'entity_type' => 'financial_title',
                'id' => $row->id,
                'label' => $row->description ?: "Vencido em {$row->due_date}",
            ])->all(),
            ['aging' => [
                '1_30' => round((float) $aging->d30, 2),
                '31_60' => round((float) $aging->d60, 2),
                '61_90' => round((float) $aging->d90, 2),
                'over_90' => round((float) $aging->d90plus, 2),
            ]],
            $direction === 'receivable' ? $balance : null,
            ProbeResult::AMOUNT_CONFIRMED,
            ['Valor confirmado = saldo em aberto de títulos já vencidos (não garante recebimento).'],
        );
    }
}
