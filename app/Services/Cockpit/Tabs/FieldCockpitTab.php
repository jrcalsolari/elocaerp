<?php

namespace App\Services\Cockpit\Tabs;

use App\Enums\EntityType;
use App\Enums\FieldVisitStatus;
use App\Models\FieldPending;
use App\Models\FieldVisit;
use App\Services\Cockpit\AbstractCockpitTab;
use App\Services\Cockpit\CockpitChartBuilderService;
use App\Services\Field\FieldModuleRegistry;
use App\Support\Status\StatusDefinitionJoin;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

class FieldCockpitTab extends AbstractCockpitTab
{
    public function id(): string
    {
        return 'campo';
    }

    public function label(): string
    {
        return 'Campo';
    }

    public function icon(): string
    {
        return 'location-crosshairs';
    }

    public function metrics(): array
    {
        if (! $this->tenantReady()) {
            return $this->payload([]);
        }

        $today = now()->startOfDay();
        $tomorrow = now()->copy()->addDay()->startOfDay();
        $tomorrowEnd = $tomorrow->copy()->endOfDay();

        $openQuery = $this->openVisitsQuery();
        $visits = (clone $openQuery)->limit(800)->get(['id', 'status', 'scheduled_at', 'responsible_technician_id', 'field_activity_type_id']);

        $counts = [
            'today' => $visits->filter(fn (FieldVisit $v) => $v->scheduled_at?->isSameDay($today))->count(),
            'overdue' => $visits->filter(fn (FieldVisit $v) => $v->scheduled_at && $v->scheduled_at->lt($today))->count(),
            'tomorrow' => $visits->filter(fn (FieldVisit $v) => $v->scheduled_at && $v->scheduled_at->between($tomorrow, $tomorrowEnd))->count(),
            'active' => FieldVisit::query()
                ->whereNull('archived_at')
                ->whereIn('status', [
                    FieldVisitStatus::EnRoute->value,
                    FieldVisitStatus::InProgress->value,
                    FieldVisitStatus::Paused->value,
                ])
                ->count(),
            'impeded' => FieldVisit::query()
                ->whereNull('archived_at')
                ->where('status', FieldVisitStatus::Impeded->value)
                ->count(),
        ];

        $slaRisk = 0;
        if (app(FieldModuleRegistry::class)->isEnabled('sla')) {
            $threshold = now()->addHours(4);
            $slaRisk = $this->openVisitsQuery()
                ->where(function (Builder $q) use ($threshold) {
                    $q->where(function (Builder $inner) use ($threshold) {
                        $inner->whereNotNull('sla_dispatch_due_at')
                            ->where('sla_dispatch_due_at', '<=', $threshold);
                    })->orWhere(function (Builder $inner) use ($threshold) {
                        $inner->whereNotNull('sla_on_site_due_at')
                            ->where('sla_on_site_due_at', '<=', $threshold);
                    });
                })
                ->count();
        }

        $completedToday = FieldVisit::query()
            ->whereNull('archived_at')
            ->where('status', FieldVisitStatus::Completed->value)
            ->where(function (Builder $q) {
                $q->whereDate('signed_at', now()->toDateString())
                    ->orWhereHas('statusEvents', fn (Builder $inner) => $inner
                        ->where('to_status', FieldVisitStatus::Completed->value)
                        ->whereDate('created_at', now()->toDateString()));
            })
            ->count();

        $widgets = [
            $this->widget('field_visits_today', 'Visitas hoje', $counts['today'], 'number', 'sky', 'field_visits_today', null, [
                'size' => 'hero',
                'icon' => 'calendar-day',
            ]),
            $this->widget('field_visits_overdue', 'Atrasadas', $counts['overdue'], 'number', 'red', 'field_visits_overdue', null, [
                'size' => 'lg',
                'icon' => 'clock',
            ]),
            $this->widget('field_visits_tomorrow', 'Amanhã', $counts['tomorrow'], 'number', 'amber', 'field_visits_tomorrow', null, [
                'size' => 'md',
            ]),
            $this->widget('field_visits_active', 'Em execução', $counts['active'], 'number', 'green', 'field_visits_active', null, [
                'size' => 'md',
                'icon' => 'person-walking',
            ]),
            $this->widget('field_visits_impeded', 'Impedidas', $counts['impeded'], 'number', 'rose', 'field_visits_impeded', null, [
                'size' => 'md',
            ]),
            $this->widget('field_sla_risk', 'SLA em risco', $slaRisk, 'number', 'red', 'field_sla_risk', null, [
                'size' => 'lg',
                'icon' => 'gauge-high',
            ]),
            $this->widget('field_visits_completed_today', 'Concluídas hoje', $completedToday, 'number', 'emerald', 'field_visits_completed_today', null, [
                'size' => 'md',
                'icon' => 'circle-check',
            ]),
        ];

        $sections = [
            ['id' => 'agenda'],
            ['id' => 'execucao'],
            ['id' => 'resultado'],
        ];

        $agendaBuckets = $this->agendaBuckets($visits, $today, $tomorrow, $tomorrowEnd);

        return $this->payload($widgets, $this->buildCharts($agendaBuckets, $counts, $slaRisk), $sections);
    }

    /**
     * @param  Collection<int, FieldVisit>  $visits
     * @return array{overdue: int, today: int, tomorrow: int, future: int, no_date: int}
     */
    private function agendaBuckets($visits, $today, $tomorrow, $tomorrowEnd): array
    {
        return [
            'overdue' => $visits->filter(fn (FieldVisit $v) => $v->scheduled_at && $v->scheduled_at->lt($today))->count(),
            'today' => $visits->filter(fn (FieldVisit $v) => $v->scheduled_at?->isSameDay($today))->count(),
            'tomorrow' => $visits->filter(fn (FieldVisit $v) => $v->scheduled_at && $v->scheduled_at->between($tomorrow, $tomorrowEnd))->count(),
            'future' => $visits->filter(fn (FieldVisit $v) => $v->scheduled_at && $v->scheduled_at->gt($tomorrowEnd))->count(),
            'no_date' => $visits->filter(fn (FieldVisit $v) => $v->scheduled_at === null)->count(),
        ];
    }

    /**
     * @param  array{overdue: int, today: int, tomorrow: int, future: int, no_date: int}  $agendaBuckets
     * @param  array<string, int>  $counts
     * @return array<int, array<string, mixed>>
     */
    private function buildCharts(array $agendaBuckets, array $counts, int $slaRisk): array
    {
        $charts = app(CockpitChartBuilderService::class);
        $days14 = $charts->dayLabels(14);
        $months = $charts->monthLabels(6);

        $withSchedule = $agendaBuckets['overdue'] + $agendaBuckets['today'] + $agendaBuckets['tomorrow']
            + $agendaBuckets['future'];
        $overduePercent = $withSchedule > 0
            ? round(($agendaBuckets['overdue'] / $withSchedule) * 100, 1)
            : 0;

        $statusCounts = StatusDefinitionJoin::countByLabel(
            FieldVisit::query()
                ->whereNull('archived_at')
                ->whereNotIn('status', collect(FieldVisitStatus::cases())->filter->isTerminal()->map->value->all()),
            EntityType::FieldVisit
        );

        $activityCounts = FieldVisit::query()
            ->whereNull('archived_at')
            ->whereNotIn('status', collect(FieldVisitStatus::cases())->filter->isTerminal()->map->value->all())
            ->with('activityType:id,name')
            ->get()
            ->groupBy(fn (FieldVisit $v) => $v->activityType?->name ?? 'Sem tipo')
            ->map->count()
            ->sortDesc()
            ->take(8);

        $technicianOpen = FieldVisit::query()
            ->whereNull('archived_at')
            ->whereNotIn('status', collect(FieldVisitStatus::cases())->filter->isTerminal()->map->value->all())
            ->with('responsibleTechnician.partner:id,name')
            ->get()
            ->groupBy(fn (FieldVisit $v) => $v->responsibleTechnician?->partner?->name ?? 'Sem colaborador')
            ->map->count()
            ->sortDesc()
            ->take(8);

        $scheduledDaily = $charts->countByDay(
            FieldVisit::query()->whereNull('archived_at'),
            14,
            'scheduled_at',
        );

        $completedMonthly = collect(range(5, 0))->map(fn (int $offset) => FieldVisit::query()
            ->whereNull('archived_at')
            ->where('status', FieldVisitStatus::Completed->value)
            ->whereYear('signed_at', now()->subMonths($offset)->year)
            ->whereMonth('signed_at', now()->subMonths($offset)->month)
            ->count())->all();

        $completedByTechnician = FieldVisit::query()
            ->whereNull('archived_at')
            ->where('status', FieldVisitStatus::Completed->value)
            ->where('signed_at', '>=', now()->subDays(30))
            ->with('responsibleTechnician.partner:id,name')
            ->get()
            ->groupBy(fn (FieldVisit $v) => $v->responsibleTechnician?->partner?->name ?? 'Sem colaborador')
            ->map->count()
            ->sortDesc()
            ->take(8);

        $openPendings = FieldPending::query()
            ->where('status', 'open')
            ->count();

        $activityDonut = $activityCounts->map(fn ($total, $name) => ['name' => $name, 'y' => $total])->values()->all();

        return [
            $charts->gauge('field_overdue_gauge', 'Visitas atrasadas', $overduePercent, [
                'subtitle' => 'Percentual sobre visitas agendadas',
            ]),
            $charts->column('field_agenda_buckets', 'Agenda de visitas', ['Atrasadas', 'Hoje', 'Amanhã', 'Futuras', 'Sem data'], [[
                'name' => 'Quantidade',
                'data' => [
                    $agendaBuckets['overdue'],
                    $agendaBuckets['today'],
                    $agendaBuckets['tomorrow'],
                    $agendaBuckets['future'],
                    $agendaBuckets['no_date'],
                ],
            ]], ['valuePrefix' => '']),
            $charts->donut('field_status_donut', 'Situação (abertas)', $charts->pluckGroupedDonut($statusCounts)),
            $charts->bar('field_open_by_technician', 'Abertas por colaborador', $technicianOpen->keys()->all(), [[
                'name' => 'Visitas',
                'data' => $technicianOpen->values()->map(fn ($v) => (int) $v)->all(),
            ]], ['emptyMessage' => 'Nenhuma visita aberta com colaborador.', 'valuePrefix' => '']),
            $charts->areaspline('field_scheduled_14d', 'Agendamentos — 14 dias', $days14, [[
                'name' => 'Visitas',
                'data' => $scheduledDaily,
            ]], ['valuePrefix' => '']),
            $charts->column('field_completed_monthly', 'Concluídas por mês', $months, [[
                'name' => 'Concluídas',
                'data' => $completedMonthly,
            ]], ['valuePrefix' => '']),
            $charts->donut('field_activity_donut', 'Por tipo de atividade', $activityDonut !== [] ? $activityDonut : []),
            $charts->bar('field_completed_technician', 'Concluídas por colaborador (30 dias)', $completedByTechnician->keys()->all(), [[
                'name' => 'Concluídas',
                'data' => $completedByTechnician->values()->map(fn ($v) => (int) $v)->all(),
            ]], ['emptyMessage' => 'Nenhuma visita concluída no período.', 'valuePrefix' => '']),
            $charts->column('field_execution_breakdown', 'Execução e pendências', ['Em execução', 'Impedidas', 'Pendências abertas'], [[
                'name' => 'Quantidade',
                'data' => [$counts['active'], $counts['impeded'], $openPendings],
            ]], ['valuePrefix' => '']),
            $charts->gauge('field_sla_risk_gauge', 'SLA em risco', $counts['active'] + $counts['today'] > 0
                ? round(($slaRisk / max(1, $counts['active'] + $counts['today'])) * 100, 1)
                : 0, [
                    'subtitle' => 'Percentual sobre visitas ativas/hoje',
                ]),
        ];
    }

    /**
     * @return Builder<FieldVisit>
     */
    private function openVisitsQuery(): Builder
    {
        $terminal = collect(FieldVisitStatus::cases())
            ->filter(fn (FieldVisitStatus $status) => $status->isTerminal())
            ->map(fn (FieldVisitStatus $status) => $status->value)
            ->all();

        return FieldVisit::query()
            ->whereNull('archived_at')
            ->whereNotIn('status', $terminal);
    }
}
