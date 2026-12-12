<?php

namespace App\Services\Financial;

use App\Enums\FinancialTitleType;
use App\Models\FinancialTitle;
use App\Models\Partner;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

class FinancialTitleSummaryService
{
    public function __construct(
        private readonly FinancialTitleStatusService $titleStatus,
    ) {}

    /** @return list<string> */
    private function openStatuses(): array
    {
        return $this->titleStatus->openForSettlementKeys();
    }

    /**
     * @return array{
     *     overdue: array{count: int, total: float},
     *     due_today: array{count: int, total: float},
     *     upcoming: array{count: int, total: float},
     *     open: array{count: int, total: float},
     *     received: array{count: int, total: float},
     *     total: array{count: int, total: float}
     * }
     */
    public function summarize(Builder $baseQuery): array
    {
        $today = now()->toDateString();

        return [
            'overdue' => $this->bucket($baseQuery, fn (Builder $query) => $query
                ->whereIn('status', $this->openStatuses())
                ->whereDate('due_date', '<', $today), outstanding: true),
            'due_today' => $this->bucket($baseQuery, fn (Builder $query) => $query
                ->whereIn('status', $this->openStatuses())
                ->whereDate('due_date', '=', $today), outstanding: true),
            'upcoming' => $this->bucket($baseQuery, fn (Builder $query) => $query
                ->whereIn('status', $this->openStatuses())
                ->whereDate('due_date', '>', $today), outstanding: true),
            'open' => $this->bucket($baseQuery, fn (Builder $query) => $query
                ->whereIn('status', $this->openStatuses()), outstanding: true),
            'received' => $this->bucket($baseQuery, fn (Builder $query) => $query
                ->where('status', $this->titleStatus->settledStatusKey())),
            'total' => $this->bucket($baseQuery, fn (Builder $query) => $query
                ->where('status', '!=', $this->titleStatus->cancelledStatusKey())),
        ];
    }

    /**
     * Títulos em aberto com vencimento entre amanhã e daqui a $days dias (hoje fica no bucket due_today).
     *
     * @return array{count: int, total: float}
     */
    public function upcomingWithinDays(Builder $baseQuery, int $days = 7): array
    {
        $from = now()->addDay()->toDateString();
        $to = now()->addDays($days)->toDateString();

        return $this->bucket($baseQuery, fn (Builder $query) => $query
            ->whereIn('status', $this->openStatuses())
            ->whereDate('due_date', '>=', $from)
            ->whereDate('due_date', '<=', $to), outstanding: true);
    }

    public function applyCardFilter(Builder $query, ?string $card): void
    {
        if ($card === null || $card === '') {
            return;
        }

        $today = now()->toDateString();

        match ($card) {
            'overdue' => $query
                ->whereIn('status', $this->openStatuses())
                ->whereDate('due_date', '<', $today),
            'due_today' => $query
                ->whereIn('status', $this->openStatuses())
                ->whereDate('due_date', '=', $today),
            'upcoming' => $query
                ->whereIn('status', $this->openStatuses())
                ->whereDate('due_date', '>', $today),
            'received' => $query->where('status', $this->titleStatus->settledStatusKey()),
            'open' => $query->whereIn('status', $this->openStatuses()),
            'total' => $query->where('status', '!=', $this->titleStatus->cancelledStatusKey()),
            default => null,
        };
    }

    public function applyPeriodFilter(Builder $query, ?string $period, ?string $start, ?string $end): void
    {
        if ($period === null || $period === '' || $period === 'all') {
            return;
        }

        [$from, $to] = match ($period) {
            'today' => [now()->copy()->startOfDay(), now()->copy()->endOfDay()],
            'this_week' => [now()->copy()->startOfWeek(), now()->copy()->endOfWeek()],
            'last_month' => [now()->copy()->subMonth()->startOfMonth(), now()->copy()->subMonth()->endOfMonth()],
            'this_month' => [now()->copy()->startOfMonth(), now()->copy()->endOfMonth()],
            'next_month' => [now()->copy()->addMonth()->startOfMonth(), now()->copy()->addMonth()->endOfMonth()],
            'custom' => ($start && $end)
                ? [Carbon::parse($start)->startOfDay(), Carbon::parse($end)->endOfDay()]
                : [null, null],
            default => [null, null],
        };

        if ($from && $to) {
            $query->whereBetween('due_date', [$from->toDateString(), $to->toDateString()]);
        }
    }

    /**
     * Série de 8 semanas (vencimento) e variação das 4 últimas contra as 4 anteriores.
     *
     * @return array<string, array{series: list<float>, delta: float|null}>
     */
    public function trends(Builder $baseQuery): array
    {
        $weekStart = now()->copy()->startOfWeek(Carbon::MONDAY)->subWeeks(7);
        $weekEnd = now()->copy()->endOfWeek(Carbon::SUNDAY);
        $today = now()->toDateString();
        $open = $this->openStatuses();
        $settled = $this->titleStatus->settledStatusKey();

        $keys = [];
        $buckets = [];
        $cursor = $weekStart->copy();

        for ($i = 0; $i < 8; $i++) {
            $key = $cursor->toDateString();
            $keys[] = $key;
            $buckets[$key] = [
                'overdue' => 0.0,
                'due_today' => 0.0,
                'upcoming' => 0.0,
                'open' => 0.0,
                'received' => 0.0,
            ];
            $cursor->addWeek();
        }

        $query = (clone $baseQuery)->setEagerLoads([])->reorder();
        $query->getQuery()->columns = null;

        $rows = $query
            ->whereDate('due_date', '>=', $weekStart->toDateString())
            ->whereDate('due_date', '<=', $weekEnd->toDateString())
            ->selectRaw('due_date as due_day, status, SUM(amount) as total, SUM('.FinancialTitle::outstandingBalanceSql().') as outstanding')
            ->groupBy('due_date', 'status')
            ->get();

        foreach ($rows as $row) {
            $due = Carbon::parse($row->due_day)->startOfWeek(Carbon::MONDAY)->toDateString();

            if (! isset($buckets[$due])) {
                continue;
            }

            $settledAmount = round((float) $row->total, 2);
            $outstanding = round((float) $row->outstanding, 2);
            $status = (string) $row->status;
            $dueDate = Carbon::parse($row->due_day)->toDateString();
            $isOpen = in_array($status, $open, true);

            if ($isOpen) {
                $buckets[$due]['open'] += $outstanding;
            }

            if ($isOpen && $dueDate < $today) {
                $buckets[$due]['overdue'] += $outstanding;
            } elseif ($isOpen && $dueDate === $today) {
                $buckets[$due]['due_today'] += $outstanding;
            } elseif ($isOpen && $dueDate > $today) {
                $buckets[$due]['upcoming'] += $outstanding;
            }

            if ($status === $settled) {
                $buckets[$due]['received'] += $settledAmount;
            }
        }

        $trends = [];

        foreach (['overdue', 'due_today', 'upcoming', 'open', 'received'] as $card) {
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
     * Aging de títulos em aberto vencidos, por parceiro da página.
     *
     * @param  list<string>  $partnerIds
     * @return array<string, array<string, array{count: int, total: float}>>|object
     */
    public function agingByPartner(array $partnerIds, FinancialTitleType $type): array|object
    {
        if ($partnerIds === []) {
            return (object) [];
        }

        $today = now()->toDateString();
        $d30 = now()->subDays(30)->toDateString();
        $d60 = now()->subDays(60)->toDateString();
        $d90 = now()->subDays(90)->toDateString();
        $balance = '(amount - COALESCE(paid_amount, 0))';

        $rows = FinancialTitle::query()
            ->where('type', $type)
            ->whereIn('partner_id', $partnerIds)
            ->whereIn('status', $this->openStatuses())
            ->whereDate('due_date', '<', $today)
            ->selectRaw('partner_id')
            ->selectRaw('SUM(CASE WHEN due_date >= ? THEN 1 ELSE 0 END) as c30', [$d30])
            ->selectRaw("SUM(CASE WHEN due_date >= ? THEN {$balance} ELSE 0 END) as t30", [$d30])
            ->selectRaw('SUM(CASE WHEN due_date < ? AND due_date >= ? THEN 1 ELSE 0 END) as c60', [$d30, $d60])
            ->selectRaw("SUM(CASE WHEN due_date < ? AND due_date >= ? THEN {$balance} ELSE 0 END) as t60", [$d30, $d60])
            ->selectRaw('SUM(CASE WHEN due_date < ? AND due_date >= ? THEN 1 ELSE 0 END) as c90', [$d60, $d90])
            ->selectRaw("SUM(CASE WHEN due_date < ? AND due_date >= ? THEN {$balance} ELSE 0 END) as t90", [$d60, $d90])
            ->selectRaw('SUM(CASE WHEN due_date < ? THEN 1 ELSE 0 END) as c90p', [$d90])
            ->selectRaw("SUM(CASE WHEN due_date < ? THEN {$balance} ELSE 0 END) as t90p", [$d90])
            ->groupBy('partner_id')
            ->get();

        $map = [];

        foreach ($rows as $row) {
            $map[(string) $row->partner_id] = [
                '1_30' => ['count' => (int) $row->c30, 'total' => round((float) $row->t30, 2)],
                '31_60' => ['count' => (int) $row->c60, 'total' => round((float) $row->t60, 2)],
                '61_90' => ['count' => (int) $row->c90, 'total' => round((float) $row->t90, 2)],
                '90_plus' => ['count' => (int) $row->c90p, 'total' => round((float) $row->t90p, 2)],
            ];
        }

        return $map === [] ? (object) [] : $map;
    }

    /**
     * Títulos em aberto do recorte, agrupados por cliente.
     *
     * @return list<array{
     *     partner_id: string|null,
     *     partner_name: string,
     *     open_count: int,
     *     open_total: float,
     *     overdue_total: float,
     *     aging: array<string, array{count: int, total: float}>
     * }>
     */
    public function openByPartner(Builder $baseQuery): array
    {
        $today = now()->toDateString();
        $d30 = now()->subDays(30)->toDateString();
        $d60 = now()->subDays(60)->toDateString();
        $d90 = now()->subDays(90)->toDateString();
        $balance = '(amount - COALESCE(paid_amount, 0))';

        $query = (clone $baseQuery)->setEagerLoads([])->reorder();
        $query->getQuery()->columns = null;

        $rows = $query
            ->whereIn('status', $this->openStatuses())
            ->selectRaw('partner_id')
            ->selectRaw('COUNT(*) as open_count')
            ->selectRaw("SUM({$balance}) as open_total")
            ->selectRaw("SUM(CASE WHEN due_date < ? THEN {$balance} ELSE 0 END) as overdue_total", [$today])
            ->selectRaw('SUM(CASE WHEN due_date < ? AND due_date >= ? THEN 1 ELSE 0 END) as c30', [$today, $d30])
            ->selectRaw("SUM(CASE WHEN due_date < ? AND due_date >= ? THEN {$balance} ELSE 0 END) as t30", [$today, $d30])
            ->selectRaw('SUM(CASE WHEN due_date < ? AND due_date >= ? THEN 1 ELSE 0 END) as c60', [$d30, $d60])
            ->selectRaw("SUM(CASE WHEN due_date < ? AND due_date >= ? THEN {$balance} ELSE 0 END) as t60", [$d30, $d60])
            ->selectRaw('SUM(CASE WHEN due_date < ? AND due_date >= ? THEN 1 ELSE 0 END) as c90', [$d60, $d90])
            ->selectRaw("SUM(CASE WHEN due_date < ? AND due_date >= ? THEN {$balance} ELSE 0 END) as t90", [$d60, $d90])
            ->selectRaw('SUM(CASE WHEN due_date < ? THEN 1 ELSE 0 END) as c90p', [$d90])
            ->selectRaw("SUM(CASE WHEN due_date < ? THEN {$balance} ELSE 0 END) as t90p", [$d90])
            ->groupBy('partner_id')
            ->orderByRaw("SUM({$balance}) DESC")
            ->limit(100)
            ->get();

        $names = Partner::query()
            ->whereIn('id', $rows->pluck('partner_id')->filter()->unique()->values()->all())
            ->pluck('name', 'id');

        return $rows->map(function ($row) use ($names): array {
            $partnerId = $row->partner_id !== null ? (string) $row->partner_id : null;

            return [
                'partner_id' => $partnerId,
                'partner_name' => $partnerId !== null
                    ? (string) ($names[$partnerId] ?? 'Cliente')
                    : 'Sem cliente',
                'open_count' => (int) $row->open_count,
                'open_total' => round((float) $row->open_total, 2),
                'overdue_total' => round((float) $row->overdue_total, 2),
                'aging' => [
                    '1_30' => ['count' => (int) $row->c30, 'total' => round((float) $row->t30, 2)],
                    '31_60' => ['count' => (int) $row->c60, 'total' => round((float) $row->t60, 2)],
                    '61_90' => ['count' => (int) $row->c90, 'total' => round((float) $row->t90, 2)],
                    '90_plus' => ['count' => (int) $row->c90p, 'total' => round((float) $row->t90p, 2)],
                ],
            ];
        })->all();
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

    /**
     * @param  callable(Builder): void  $apply
     * @return array{count: int, total: float}
     */
    private function bucket(Builder $baseQuery, callable $apply, bool $outstanding = false): array
    {
        $query = clone $baseQuery;
        $apply($query);

        $column = $outstanding
            ? DB::raw(FinancialTitle::outstandingBalanceSql())
            : 'amount';

        return [
            'count' => (clone $query)->count(),
            'total' => round((float) (clone $query)->sum($column), 2),
        ];
    }
}
