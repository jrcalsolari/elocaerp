<?php

namespace App\Services\Cockpit\Tabs;

use App\Enums\CommercialDocumentType;
use App\Enums\EntityType;
use App\Enums\ServiceOrderPriority;
use App\Enums\StatusCapability;
use App\Models\CommercialDocument;
use App\Services\Cockpit\AbstractCockpitTab;
use App\Services\Cockpit\CockpitChartBuilderService;
use App\Services\Cockpit\CockpitFinancialDimensionChartService;
use App\Services\Cockpit\CockpitProductChartService;
use App\Support\Status\BaseState;
use App\Support\Status\StatusDefinitionJoin;
use App\Support\Status\StatusModuleRegistry;

class ServiceOrderCockpitTab extends AbstractCockpitTab
{
    public function id(): string
    {
        return 'os';
    }

    public function label(): string
    {
        return 'Ordens de serviço';
    }

    public function icon(): string
    {
        return 'screwdriver-wrench';
    }

    public function metrics(): array
    {
        if (! $this->tenantReady()) {
            return $this->payload([]);
        }

        $orders = CommercialDocument::query()
            ->where('type', CommercialDocumentType::ServiceOrder)
            ->whereNotIn('status', ['cancelled'])
            ->limit(500)
            ->get(['id', 'priority', 'due_at', 'total', 'created_at', 'status']);

        $today = now()->startOfDay();
        $tomorrow = now()->copy()->addDay()->startOfDay();
        $openOrders = CommercialDocument::query()
            ->where('type', CommercialDocumentType::ServiceOrder)
            ->whereIn('status', ['open', 'in_progress', 'waiting_parts']);

        $deadlines = [
            'overdue' => (clone $openOrders)->whereNotNull('due_at')->where('due_at', '<', $today)->count(),
            'today' => (clone $openOrders)->whereNotNull('due_at')->whereBetween('due_at', [$today, $today->copy()->endOfDay()])->count(),
            'tomorrow' => (clone $openOrders)->whereNotNull('due_at')->whereBetween('due_at', [$tomorrow, $tomorrow->copy()->endOfDay()])->count(),
            'future' => (clone $openOrders)->whereNotNull('due_at')->where('due_at', '>', $tomorrow->copy()->endOfDay())->count(),
            'no_due' => (clone $openOrders)->whereNull('due_at')->count(),
        ];

        $priorities = collect(ServiceOrderPriority::cases())
            ->mapWithKeys(fn (ServiceOrderPriority $priority) => [
                $priority->value => $orders->where('priority', $priority->value)->count(),
            ])
            ->all();

        $deadlineCards = [
            ['key' => 'overdue', 'label' => 'Vencidas', 'tone' => 'red', 'scope' => 'os_overdue'],
            ['key' => 'today', 'label' => 'Hoje', 'tone' => 'amber', 'scope' => 'os_today'],
            ['key' => 'tomorrow', 'label' => 'Amanhã', 'tone' => 'sky', 'scope' => 'os_tomorrow'],
            ['key' => 'future', 'label' => 'Futuras', 'tone' => 'green', 'scope' => 'os_future'],
            ['key' => 'no_due', 'label' => 'Sem prazo', 'tone' => 'gray', 'scope' => 'os_no_due'],
        ];

        $priorityTones = [
            'low' => 'gray',
            'medium' => 'sky',
            'high' => 'amber',
            'urgent' => 'rose',
            'very_urgent' => 'red',
        ];

        $widgets = [];

        foreach ($deadlineCards as $card) {
            $widgets[] = $this->widget(
                "deadline_{$card['key']}",
                $card['label'],
                $deadlines[$card['key']],
                'number',
                $card['tone'],
                $card['scope'],
                null,
                [
                    'size' => $card['key'] === 'overdue' ? 'lg' : 'md',
                ],
            );
        }

        foreach (ServiceOrderPriority::cases() as $priority) {
            $widgets[] = $this->widget(
                "priority_{$priority->value}",
                $priority->label(),
                $priorities[$priority->value] ?? 0,
                'number',
                $priorityTones[$priority->value] ?? 'gray',
                "os_priority_{$priority->value}",
                null,
                ['size' => 'sm'],
            );
        }

        $sections = [
            ['id' => 'deadlines'],
            ['id' => 'priorities'],
        ];

        return $this->payload($widgets, $this->buildCharts($deadlines, $orders->count(), $priorities), $sections);
    }

    /**
     * @param  array<string, int>  $deadlines
     * @param  array<string, int>  $priorities
     * @return array<int, array<string, mixed>>
     */
    private function buildCharts(array $deadlines, int $totalOrders, array $priorities): array
    {
        $charts = app(CockpitChartBuilderService::class);
        $months = $charts->monthLabels(6);

        $withDue = $totalOrders - $deadlines['no_due'];
        $overduePercent = $withDue > 0
            ? round(($deadlines['overdue'] / $withDue) * 100, 1)
            : 0;

        $financialStatusKeys = collect(app(StatusModuleRegistry::class)->for(EntityType::ServiceOrder)->baseStates())
            ->filter(fn (BaseState $base) => $base->has(StatusCapability::PostsFinancial))
            ->map(fn (BaseState $base) => $base->key)
            ->values();

        $billingByMonth = $charts->sumByMonth(
            CommercialDocument::query()
                ->where('type', CommercialDocumentType::ServiceOrder)
                ->whereIn('status', $financialStatusKeys)
                ->where('created_at', '>=', now()->subMonths(5)->startOfMonth()),
            'total',
        );

        $openByMonth = $charts->countByMonth(
            CommercialDocument::query()
                ->where('type', CommercialDocumentType::ServiceOrder)
                ->whereNotIn('status', ['cancelled', 'completed']),
        );

        $billingByTechnician = CommercialDocument::query()
            ->where('type', CommercialDocumentType::ServiceOrder)
            ->whereIn('status', $financialStatusKeys)
            ->with(['parties' => fn ($query) => $query->where('role', 'technician')->with('partner:id,name')])
            ->get()
            ->flatMap(fn ($order) => $order->parties->map(fn ($party) => [
                'name' => $party->partner?->name ?? 'Sem técnico',
                'total' => (float) $order->total,
            ]))
            ->groupBy('name')
            ->map(fn ($rows, $name) => [
                'name' => $name,
                'total' => round(collect($rows)->sum('total'), 2),
            ])
            ->values()
            ->sortByDesc('total')
            ->take(8)
            ->values()
            ->all();

        $statusCounts = StatusDefinitionJoin::countByLabel(
            CommercialDocument::query()
                ->where('type', CommercialDocumentType::ServiceOrder)
                ->whereNotIn('status', ['cancelled']),
            EntityType::ServiceOrder
        );

        $priorityData = collect(ServiceOrderPriority::cases())->map(fn (ServiceOrderPriority $p) => [
            'name' => $p->label(),
            'y' => $priorities[$p->value] ?? 0,
        ])->filter(fn ($row) => $row['y'] > 0)->values()->all();

        $days14 = $charts->dayLabels(14);
        $createdDaily = $charts->countByDay(
            CommercialDocument::query()
                ->where('type', CommercialDocumentType::ServiceOrder)
                ->whereNotIn('status', ['cancelled']),
        );

        $countByTechnician = CommercialDocument::query()
            ->where('type', CommercialDocumentType::ServiceOrder)
            ->whereNotIn('status', ['cancelled', 'completed'])
            ->with(['parties' => fn ($query) => $query->where('role', 'technician')->with('partner:id,name')])
            ->get()
            ->flatMap(fn ($order) => $order->parties->map(fn ($party) => $party->partner?->name ?? 'Sem técnico'))
            ->countBy()
            ->sortDesc()
            ->take(8);

        return [
            $charts->gauge('os_overdue_gauge', 'O.S. vencidas', $overduePercent, [
                'subtitle' => 'Percentual sobre ordens com prazo',
            ]),
            $charts->column('os_deadlines', 'O.S. por prazo', ['Vencidas', 'Hoje', 'Amanhã', 'Futuras', 'Sem prazo'], [[
                'name' => 'Quantidade',
                'data' => [
                    $deadlines['overdue'],
                    $deadlines['today'],
                    $deadlines['tomorrow'],
                    $deadlines['future'],
                    $deadlines['no_due'],
                ],
            ]], ['valuePrefix' => '']),
            $charts->column('os_billing_month', 'Faturamento mensal', $months, [[
                'name' => 'Faturamento',
                'data' => $billingByMonth,
            ]]),
            $charts->column('os_open_monthly', 'O.S. abertas (6 meses)', $months, [[
                'name' => 'Abertas',
                'data' => $openByMonth,
            ]], ['valuePrefix' => '']),
            $charts->bar('os_billing_technician', 'Faturamento por técnico', collect($billingByTechnician)->pluck('name')->all(), [[
                'name' => 'Faturamento',
                'data' => collect($billingByTechnician)->pluck('total')->map(fn ($v) => (float) $v)->all(),
            ]], ['emptyMessage' => 'Sem O.S. concretizadas com técnico no período.']),
            $charts->donut('os_priority_donut', 'Por prioridade', $priorityData !== [] ? $priorityData : [], [
                'emptyMessage' => 'Nenhuma O.S. com prioridade registrada.',
            ]),
            $charts->donut('os_status_donut', 'Por status', $charts->pluckGroupedDonut($statusCounts)),
            $charts->areaspline('os_created_14d', 'O.S. criadas — 14 dias', $days14, [[
                'name' => 'O.S.',
                'data' => $createdDaily,
            ]], ['valuePrefix' => '']),
            $charts->bar('os_open_by_technician', 'O.S. abertas por técnico', $countByTechnician->keys()->all(), [[
                'name' => 'Abertas',
                'data' => $countByTechnician->values()->map(fn ($v) => (int) $v)->all(),
            ]], ['emptyMessage' => 'Nenhuma O.S. aberta com técnico.', 'valuePrefix' => '']),
            $charts->productBar('os_top_products', 'Top produtos/peças em O.S. (90 dias)', app(CockpitProductChartService::class)->topByDocumentTypes([CommercialDocumentType::ServiceOrder], 90)),
            $charts->productBar('os_top_products_qty', 'Top produtos — quantidade em O.S. (90 dias)', app(CockpitProductChartService::class)->topByDocumentTypesQuantity([CommercialDocumentType::ServiceOrder], 90), 'quantity'),
            $charts->dimensionBar('os_cost_center', 'O.S. por centro de custo (90 dias)', app(CockpitFinancialDimensionChartService::class)->topCostCentersByDocuments([CommercialDocumentType::ServiceOrder], 90)),
            $charts->dimensionBar('os_chart_account', 'Plano de contas — títulos de O.S. (90 dias)', app(CockpitFinancialDimensionChartService::class)->topChartOfAccountsByLinkedTitles([CommercialDocumentType::ServiceOrder], null, 90)),
        ];
    }
}
