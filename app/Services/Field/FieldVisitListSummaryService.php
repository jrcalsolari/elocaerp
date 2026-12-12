<?php

namespace App\Services\Field;

use App\Enums\FieldVisitStatus;
use App\Models\FieldVisit;
use App\Services\Cockpit\CockpitChartBuilderService;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;

class FieldVisitListSummaryService
{
    /**
     * @return list<string>
     */
    public function openStatusValues(): array
    {
        return collect(FieldVisitStatus::cases())
            ->filter(fn (FieldVisitStatus $status) => ! $status->isTerminal())
            ->map(fn (FieldVisitStatus $status) => $status->value)
            ->all();
    }

    /**
     * @return array<string, array{count: int}>
     */
    public function summarize(Builder $baseQuery): array
    {
        $today = Carbon::today();
        $tomorrow = Carbon::tomorrow();
        $tomorrowEnd = Carbon::tomorrow()->endOfDay();
        $open = $this->openStatusValues();

        return [
            'today' => $this->bucket($baseQuery, fn (Builder $query) => $query
                ->whereIn('status', $open)
                ->whereDate('scheduled_at', $today)),
            'overdue' => $this->bucket($baseQuery, fn (Builder $query) => $query
                ->whereIn('status', $open)
                ->whereDate('scheduled_at', '<', $today)),
            'tomorrow' => $this->bucket($baseQuery, fn (Builder $query) => $query
                ->whereBetween('scheduled_at', [$tomorrow, $tomorrowEnd])),
            'active' => $this->bucket($baseQuery, fn (Builder $query) => $query->whereIn('status', [
                FieldVisitStatus::EnRoute->value,
                FieldVisitStatus::InProgress->value,
                FieldVisitStatus::Paused->value,
            ])),
            'impeded' => $this->bucket($baseQuery, fn (Builder $query) => $query
                ->where('status', FieldVisitStatus::Impeded->value)),
            'completed_today' => $this->bucket($baseQuery, fn (Builder $query) => $query
                ->where('status', FieldVisitStatus::Completed->value)
                ->where(function (Builder $builder) {
                    $builder->whereDate('signed_at', Carbon::today())
                        ->orWhereHas('statusEvents', fn (Builder $inner) => $inner
                            ->where('to_status', FieldVisitStatus::Completed->value)
                            ->whereDate('created_at', Carbon::today()));
                })),
            'sla_risk' => $this->bucket($baseQuery, fn (Builder $query) => $this->applySlaRiskScope($query, $open)),
        ];
    }

    public function applyCardFilter(Builder $query, ?string $card): void
    {
        if ($card === null || $card === '') {
            return;
        }

        $today = Carbon::today();
        $tomorrow = Carbon::tomorrow();
        $tomorrowEnd = Carbon::tomorrow()->endOfDay();
        $open = $this->openStatusValues();

        match ($card) {
            'today' => $query
                ->whereIn('status', $open)
                ->whereDate('scheduled_at', $today),
            'overdue' => $query
                ->whereIn('status', $open)
                ->whereDate('scheduled_at', '<', $today),
            'tomorrow' => $query->whereBetween('scheduled_at', [$tomorrow, $tomorrowEnd]),
            'active' => $query->whereIn('status', [
                FieldVisitStatus::EnRoute->value,
                FieldVisitStatus::InProgress->value,
                FieldVisitStatus::Paused->value,
            ]),
            'impeded' => $query->where('status', FieldVisitStatus::Impeded->value),
            'completed_today' => $query
                ->where('status', FieldVisitStatus::Completed->value)
                ->where(function (Builder $builder) {
                    $builder->whereDate('signed_at', Carbon::today())
                        ->orWhereHas('statusEvents', fn (Builder $inner) => $inner
                            ->where('to_status', FieldVisitStatus::Completed->value)
                            ->whereDate('created_at', Carbon::today()));
                }),
            'sla_risk' => $this->applySlaRiskScope($query, $open),
            default => null,
        };
    }

    /**
     * Série de 8 semanas (agendamento) e variação das 4 últimas contra as 4 anteriores.
     *
     * @return array<string, array{series: list<int>, delta: float|null}>
     */
    public function trends(Builder $baseQuery): array
    {
        $weekStart = now()->copy()->startOfWeek(Carbon::MONDAY)->subWeeks(7);
        $weekEnd = now()->copy()->endOfWeek(Carbon::SUNDAY);
        $today = Carbon::today();
        $tomorrow = Carbon::tomorrow();
        $tomorrowEnd = Carbon::tomorrow()->endOfDay();
        $open = $this->openStatusValues();

        $keys = [];
        $buckets = [];
        $cursor = $weekStart->copy();

        for ($i = 0; $i < 8; $i++) {
            $key = $cursor->toDateString();
            $keys[] = $key;
            $buckets[$key] = [
                'today' => 0,
                'overdue' => 0,
                'tomorrow' => 0,
                'active' => 0,
                'impeded' => 0,
                'completed_today' => 0,
                'sla_risk' => 0,
            ];
            $cursor->addWeek();
        }

        $query = (clone $baseQuery)->setEagerLoads([])->reorder();
        $query->getQuery()->columns = null;

        $visits = $query
            ->whereNotNull('scheduled_at')
            ->where('scheduled_at', '>=', $weekStart->copy()->startOfDay())
            ->where('scheduled_at', '<=', $weekEnd->copy()->endOfDay())
            ->get(['id', 'status', 'scheduled_at', 'signed_at', 'sla_dispatch_due_at', 'sla_on_site_due_at']);

        $slaEnabled = app(FieldModuleRegistry::class)->isEnabled('sla');
        $slaThreshold = now()->addHours(4);

        foreach ($visits as $visit) {
            $week = $visit->scheduled_at?->copy()->startOfWeek(Carbon::MONDAY)->toDateString();

            if ($week === null || ! isset($buckets[$week])) {
                continue;
            }

            $status = FieldVisitStatus::tryFrom((string) $visit->status);
            $isOpen = $status !== null && ! $status->isTerminal();

            if ($isOpen && $visit->scheduled_at?->isSameDay($today)) {
                $buckets[$week]['today']++;
            }

            if ($isOpen && $visit->scheduled_at && $visit->scheduled_at->lt($today)) {
                $buckets[$week]['overdue']++;
            }

            if ($visit->scheduled_at && $visit->scheduled_at->between($tomorrow, $tomorrowEnd)) {
                $buckets[$week]['tomorrow']++;
            }

            if (in_array($visit->status, [
                FieldVisitStatus::EnRoute->value,
                FieldVisitStatus::InProgress->value,
                FieldVisitStatus::Paused->value,
            ], true)) {
                $buckets[$week]['active']++;
            }

            if ($visit->status === FieldVisitStatus::Impeded->value) {
                $buckets[$week]['impeded']++;
            }

            if ($slaEnabled && $isOpen && $this->visitSlaAtRisk($visit, $slaThreshold)) {
                $buckets[$week]['sla_risk']++;
            }
        }

        $completedTodayQuery = (clone $baseQuery)->setEagerLoads([])->reorder();
        $completedTodayQuery->getQuery()->columns = null;
        $completedVisits = $completedTodayQuery
            ->where('status', FieldVisitStatus::Completed->value)
            ->where('signed_at', '>=', $weekStart->copy()->startOfDay())
            ->where('signed_at', '<=', $weekEnd->copy()->endOfDay())
            ->get(['signed_at']);

        foreach ($completedVisits as $visit) {
            if ($visit->signed_at === null) {
                continue;
            }

            $week = $visit->signed_at->copy()->startOfWeek(Carbon::MONDAY)->toDateString();

            if (isset($buckets[$week]) && $visit->signed_at->isSameDay(Carbon::today())) {
                $buckets[$week]['completed_today']++;
            }
        }

        $trends = [];

        foreach (array_keys($buckets[$keys[0]]) as $card) {
            $series = array_map(
                fn (string $key) => $buckets[$key][$card],
                $keys,
            );
            $hasValue = array_sum($series) > 0;

            $trends[$card] = [
                'series' => $hasValue ? $series : [],
                'delta' => $this->periodDelta($series),
            ];
        }

        return $trends;
    }

    /**
     * @return array{
     *     daily: array{categories: list<string>, scheduled: list<int>},
     *     status: list<array{name: string, count: int}>,
     *     agenda: list<array{name: string, count: int}>
     * }
     */
    public function charts(Builder $baseQuery): array
    {
        $charts = app(CockpitChartBuilderService::class);
        $days14 = $charts->dayLabels(14);

        $scheduledDaily = $charts->countByDay(
            (clone $baseQuery)->setEagerLoads([])->reorder(),
            14,
            'scheduled_at',
        );

        $terminal = collect(FieldVisitStatus::cases())
            ->filter(fn (FieldVisitStatus $status) => $status->isTerminal())
            ->map(fn (FieldVisitStatus $status) => $status->value)
            ->all();

        $statusCounts = (clone $baseQuery)->setEagerLoads([])->reorder()
            ->whereNotIn('status', $terminal)
            ->selectRaw('status, count(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status');

        $status = $statusCounts
            ->map(fn ($total, $status) => [
                'name' => FieldVisitStatus::tryFrom((string) $status)?->label() ?? (string) $status,
                'count' => (int) $total,
            ])
            ->values()
            ->all();

        $open = $this->openStatusValues();
        $today = Carbon::today();
        $tomorrow = Carbon::tomorrow();
        $tomorrowEnd = Carbon::tomorrow()->endOfDay();

        $openVisits = (clone $baseQuery)->setEagerLoads([])->reorder()
            ->whereIn('status', $open)
            ->get(['scheduled_at']);

        $agenda = [
            ['name' => 'Atrasadas', 'count' => $openVisits->filter(fn (FieldVisit $v) => $v->scheduled_at && $v->scheduled_at->lt($today))->count()],
            ['name' => 'Hoje', 'count' => $openVisits->filter(fn (FieldVisit $v) => $v->scheduled_at?->isSameDay($today))->count()],
            ['name' => 'Amanhã', 'count' => $openVisits->filter(fn (FieldVisit $v) => $v->scheduled_at && $v->scheduled_at->between($tomorrow, $tomorrowEnd))->count()],
            ['name' => 'Futuras', 'count' => $openVisits->filter(fn (FieldVisit $v) => $v->scheduled_at && $v->scheduled_at->gt($tomorrowEnd))->count()],
            ['name' => 'Sem data', 'count' => $openVisits->filter(fn (FieldVisit $v) => $v->scheduled_at === null)->count()],
        ];

        return [
            'daily' => [
                'categories' => $days14,
                'scheduled' => $scheduledDaily,
            ],
            'status' => $status,
            'agenda' => $agenda,
        ];
    }

    /**
     * @param  list<string>  $openStatuses
     */
    private function applySlaRiskScope(Builder $query, array $openStatuses): void
    {
        $query->whereIn('status', $openStatuses);

        if (! app(FieldModuleRegistry::class)->isEnabled('sla')) {
            $query->whereRaw('1 = 0');

            return;
        }

        $threshold = now()->addHours(4);
        $query->where(function (Builder $q) use ($threshold) {
            $q->where(function (Builder $inner) use ($threshold) {
                $inner->whereNotNull('sla_dispatch_due_at')
                    ->where('sla_dispatch_due_at', '<=', $threshold);
            })->orWhere(function (Builder $inner) use ($threshold) {
                $inner->whereNotNull('sla_on_site_due_at')
                    ->where('sla_on_site_due_at', '<=', $threshold);
            });
        });
    }

    private function visitSlaAtRisk(FieldVisit $visit, Carbon $threshold): bool
    {
        if ($visit->sla_dispatch_due_at && $visit->sla_dispatch_due_at->lte($threshold)) {
            return true;
        }

        if ($visit->sla_on_site_due_at && $visit->sla_on_site_due_at->lte($threshold)) {
            return true;
        }

        return false;
    }

    /**
     * @return array{count: int}
     */
    private function bucket(Builder $baseQuery, callable $apply): array
    {
        $query = clone $baseQuery;
        $apply($query);

        return [
            'count' => (clone $query)->count(),
        ];
    }

    /**
     * @param  list<int>  $series
     */
    private function periodDelta(array $series): ?float
    {
        $previous = array_sum(array_slice($series, 0, 4));
        $current = array_sum(array_slice($series, 4, 4));

        if ($previous === 0 && $current === 0) {
            return null;
        }

        if ($previous === 0) {
            return $current > 0 ? 100.0 : null;
        }

        return round((($current - $previous) / $previous) * 100, 1);
    }
}
