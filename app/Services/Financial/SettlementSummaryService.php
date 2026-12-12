<?php

namespace App\Services\Financial;

use App\Enums\FinancialTitleType;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;

class SettlementSummaryService
{
    /**
     * @return array{
     *     total: array{count: int, total: float},
     *     receivable: array{count: int, total: float},
     *     payable: array{count: int, total: float},
     *     reversed: array{count: int, total: float}
     * }
     */
    public function summarize(Builder $baseQuery): array
    {
        return [
            'total' => $this->bucket($baseQuery, fn (Builder $query) => $query->whereDoesntHave('reversal')),
            'receivable' => $this->bucket($baseQuery, fn (Builder $query) => $query
                ->whereDoesntHave('reversal')
                ->whereHas('title', fn (Builder $title) => $title->where('type', FinancialTitleType::Receivable))),
            'payable' => $this->bucket($baseQuery, fn (Builder $query) => $query
                ->whereDoesntHave('reversal')
                ->whereHas('title', fn (Builder $title) => $title->where('type', FinancialTitleType::Payable))),
            'reversed' => $this->bucket($baseQuery, fn (Builder $query) => $query->whereHas('reversal')),
        ];
    }

    public function applyCardFilter(Builder $query, ?string $card): void
    {
        if ($card === null || $card === '') {
            return;
        }

        match ($card) {
            'total' => $query->whereDoesntHave('reversal'),
            'receivable' => $query
                ->whereDoesntHave('reversal')
                ->whereHas('title', fn (Builder $title) => $title->where('type', FinancialTitleType::Receivable)),
            'payable' => $query
                ->whereDoesntHave('reversal')
                ->whereHas('title', fn (Builder $title) => $title->where('type', FinancialTitleType::Payable)),
            'reversed' => $query->whereHas('reversal'),
            default => null,
        };
    }

    /**
     * Série de 8 semanas (data da baixa) e variação das 4 últimas contra as 4 anteriores.
     *
     * @return array<string, array{series: list<float>, delta: float|null}>
     */
    public function trends(Builder $baseQuery): array
    {
        $weekStart = now()->copy()->startOfWeek(Carbon::MONDAY)->subWeeks(7);
        $weekEnd = now()->copy()->endOfWeek(Carbon::SUNDAY);

        $keys = [];
        $buckets = [];
        $cursor = $weekStart->copy();

        for ($i = 0; $i < 8; $i++) {
            $key = $cursor->toDateString();
            $keys[] = $key;
            $buckets[$key] = [
                'total' => 0.0,
                'receivable' => 0.0,
                'payable' => 0.0,
                'reversed' => 0.0,
            ];
            $cursor->addWeek();
        }

        $inner = (clone $baseQuery)->setEagerLoads([])->reorder();
        $inner->getQuery()->columns = null;

        $titleTypeSql = '(SELECT settlement_titles.type FROM financial_titles AS settlement_titles WHERE settlement_titles.id = financial_settlements.financial_title_id)';
        $reversedSql = 'CASE WHEN EXISTS (SELECT 1 FROM financial_settlement_reversals AS settlement_reversals WHERE settlement_reversals.financial_settlement_id = financial_settlements.id) THEN 1 ELSE 0 END';

        $inner
            ->whereDate('financial_settlements.settled_at', '>=', $weekStart->toDateString())
            ->whereDate('financial_settlements.settled_at', '<=', $weekEnd->toDateString())
            ->selectRaw('financial_settlements.settled_at as settled_day')
            ->selectRaw("{$titleTypeSql} as title_type")
            ->selectRaw("{$reversedSql} as is_reversed")
            ->selectRaw('financial_settlements.amount as amount');

        $rows = $inner->getConnection()
            ->query()
            ->fromSub($inner->toBase(), 'settlement_weeks')
            ->selectRaw('settled_day, title_type, is_reversed, SUM(amount) as total')
            ->groupBy('settled_day', 'title_type', 'is_reversed')
            ->get();

        foreach ($rows as $row) {
            $week = Carbon::parse($row->settled_day)->startOfWeek(Carbon::MONDAY)->toDateString();

            if (! isset($buckets[$week])) {
                continue;
            }

            $amount = round((float) $row->total, 2);
            $reversed = (int) $row->is_reversed === 1;
            $type = (string) $row->title_type;

            if ($reversed) {
                $buckets[$week]['reversed'] += $amount;

                continue;
            }

            $buckets[$week]['total'] += $amount;

            if ($type === FinancialTitleType::Receivable->value) {
                $buckets[$week]['receivable'] += $amount;
            }

            if ($type === FinancialTitleType::Payable->value) {
                $buckets[$week]['payable'] += $amount;
            }
        }

        $trends = [];

        foreach (['total', 'receivable', 'payable', 'reversed'] as $card) {
            $series = array_map(
                fn (string $key) => round($buckets[$key][$card], 2),
                $keys,
            );
            $hasValue = array_sum($series) > 0;

            $trends[$card] = [
                'series' => $hasValue ? $series : [],
                'delta' => $hasValue ? $this->periodDelta($series) : null,
            ];
        }

        return $trends;
    }

    /**
     * @param  callable(Builder): void  $apply
     * @return array{count: int, total: float}
     */
    private function bucket(Builder $baseQuery, callable $apply): array
    {
        $query = clone $baseQuery;
        $apply($query);

        return [
            'count' => (clone $query)->count(),
            'total' => round((float) (clone $query)->sum('financial_settlements.amount'), 2),
        ];
    }

    /**
     * @param  list<float>  $series
     */
    private function periodDelta(array $series): ?float
    {
        $previous = array_sum(array_slice($series, 0, 4));
        $current = array_sum(array_slice($series, 4, 4));

        if ($previous == 0.0 && $current == 0.0) {
            return null;
        }

        if ($previous == 0.0) {
            return $current > 0 ? 100.0 : null;
        }

        return round((($current - $previous) / $previous) * 100, 1);
    }
}
