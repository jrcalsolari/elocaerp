<?php

namespace App\Services\Cockpit\Tabs;

use App\Enums\CommercialDocumentType;
use App\Enums\EntityType;
use App\Enums\TicketPriority;
use App\Enums\TicketStatus;
use App\Models\CommercialDocument;
use App\Models\TicketDetail;
use App\Services\Cockpit\AbstractCockpitTab;
use App\Services\Cockpit\CockpitChartBuilderService;
use App\Services\Cockpit\CockpitProductChartService;
use App\Services\Cockpit\CockpitSparklineService;
use App\Services\Operation\TicketDashboard;
use App\Support\Status\StatusDefinitionJoin;

class TicketsCockpitTab extends AbstractCockpitTab
{
    public function id(): string
    {
        return 'atendimentos';
    }

    public function label(): string
    {
        return 'Atendimentos';
    }

    public function icon(): string
    {
        return 'headset';
    }

    public function metrics(): array
    {
        if (! $this->tenantReady()) {
            return $this->payload([]);
        }

        $sparklines = app(CockpitSparklineService::class);

        $open = CommercialDocument::query()
            ->where('type', CommercialDocumentType::Ticket)
            ->whereIn('status', [TicketStatus::Open->value, TicketStatus::InProgress->value])
            ->count();

        $slaBreached = app(TicketDashboard::class)->stats()['breached'];

        $resolved = CommercialDocument::query()
            ->where('type', CommercialDocumentType::Ticket)
            ->where('status', TicketStatus::Resolved->value)
            ->count();

        $widgets = [
            $this->widget('tickets_open', 'Chamados abertos', $open, 'number', 'sky', 'tickets_open', null, [
                'size' => 'hero',
                'icon' => 'headset',
                'sparkline' => $sparklines->openTicketsDailyCounts(),
            ]),
            $this->widget('tickets_sla_risk', 'SLA violado', $slaBreached, 'number', 'red', 'tickets_sla_risk', null, [
                'size' => 'lg',
                'icon' => 'gauge-high',
            ]),
            $this->widget('tickets_resolved', 'Aguardando encerramento', $resolved, 'number', 'amber', 'tickets_resolved', null, [
                'size' => 'md',
                'icon' => 'circle-check',
            ]),
        ];

        return $this->payload($widgets, $this->buildCharts($open, $slaBreached));
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function buildCharts(int $open, int $slaBreached): array
    {
        $charts = app(CockpitChartBuilderService::class);
        $days14 = $charts->dayLabels(14);
        $months = $charts->monthLabels(6);

        $slaCompliance = $open > 0
            ? round((($open - $slaBreached) / $open) * 100, 1)
            : 100;

        $priorityCounts = TicketDetail::query()
            ->whereHas('commercialDocument', fn ($q) => $q
                ->where('type', CommercialDocumentType::Ticket)
                ->whereIn('status', [TicketStatus::Open->value, TicketStatus::InProgress->value]))
            ->selectRaw('priority, count(*) as total')
            ->groupBy('priority')
            ->pluck('total', 'priority');

        $statusCounts = StatusDefinitionJoin::countByLabel(
            CommercialDocument::query()
                ->where('type', CommercialDocumentType::Ticket),
            EntityType::Ticket
        );

        $openCounts = app(CockpitSparklineService::class)->openTicketsDailyCounts(14);

        $createdDaily = collect(range(13, 0))->map(fn ($offset) => CommercialDocument::query()
            ->where('type', CommercialDocumentType::Ticket)
            ->whereDate('created_at', now()->subDays($offset)->toDateString())
            ->count())->all();

        $resolvedDaily = collect(range(13, 0))->map(fn ($offset) => CommercialDocument::query()
            ->where('type', CommercialDocumentType::Ticket)
            ->where('status', TicketStatus::Resolved->value)
            ->whereDate('updated_at', now()->subDays($offset)->toDateString())
            ->count())->all();

        $createdMonthly = $charts->countByMonth(
            CommercialDocument::query()->where('type', CommercialDocumentType::Ticket),
        );

        $resolvedMonthly = collect(range(5, 0))->map(fn (int $offset) => CommercialDocument::query()
            ->where('type', CommercialDocumentType::Ticket)
            ->where('status', TicketStatus::Resolved->value)
            ->whereYear('updated_at', now()->subMonths($offset)->year)
            ->whereMonth('updated_at', now()->subMonths($offset)->month)
            ->count())->all();

        $closedMonthly = $charts->countByMonth(
            CommercialDocument::query()
                ->where('type', CommercialDocumentType::Ticket)
                ->where('status', TicketStatus::Closed->value),
            'updated_at',
        );

        $waitingCount = CommercialDocument::query()
            ->where('type', CommercialDocumentType::Ticket)
            ->where('status', TicketStatus::Waiting->value)
            ->count();
        $inProgressCount = CommercialDocument::query()
            ->where('type', CommercialDocumentType::Ticket)
            ->where('status', TicketStatus::InProgress->value)
            ->count();
        $openOnlyCount = CommercialDocument::query()
            ->where('type', CommercialDocumentType::Ticket)
            ->where('status', TicketStatus::Open->value)
            ->count();

        return [
            $charts->gauge('tickets_sla_gauge', 'Conformidade SLA', $slaCompliance, [
                'subtitle' => 'Chamados dentro do prazo',
            ]),
            $charts->areaspline('tickets_open_14d', 'Chamados abertos — 14 dias', $days14, [[
                'name' => 'Abertos',
                'data' => $openCounts,
            ]], ['colSpan' => 2, 'valuePrefix' => '']),
            $charts->column('tickets_created_resolved_14d', 'Criados vs resolvidos — 14 dias', $days14, [
                ['name' => 'Criados', 'data' => $createdDaily],
                ['name' => 'Resolvidos', 'data' => $resolvedDaily],
            ], ['valuePrefix' => '']),
            $charts->bar('tickets_by_priority', 'Chamados por prioridade', $priorityCounts->keys()->map(function ($priority) {
                $enum = TicketPriority::tryFrom($priority);

                return $enum?->label() ?? ucfirst($priority);
            })->all(), [[
                'name' => 'Abertos',
                'data' => $priorityCounts->values()->map(fn ($v) => (int) $v)->all(),
            ]], ['emptyMessage' => 'Nenhum chamado aberto.', 'valuePrefix' => '']),
            $charts->donut('tickets_status_donut', 'Chamados por status', $charts->pluckGroupedDonut($statusCounts)),
            $charts->column('tickets_monthly_6m', 'Volume mensal (6 meses)', $months, [
                ['name' => 'Criados', 'data' => $createdMonthly],
                ['name' => 'Resolvidos', 'data' => $resolvedMonthly],
            ], ['valuePrefix' => '']),
            $charts->column('tickets_open_breakdown', 'Abertos por situação', ['Abertos', 'Em atendimento', 'Aguardando'], [[
                'name' => 'Chamados',
                'data' => [$openOnlyCount, $inProgressCount, $waitingCount],
            ]], ['valuePrefix' => '']),
            $charts->column('tickets_closed_6m', 'Encerrados (6 meses)', $months, [[
                'name' => 'Encerrados',
                'data' => $closedMonthly,
            ]], ['valuePrefix' => '']),
            $charts->gauge('tickets_sla_risk_gauge', 'SLA violado', $open > 0 ? round(($slaBreached / $open) * 100, 1) : 0, [
                'subtitle' => 'Percentual dos abertos',
            ]),
            $charts->productBar('tickets_top_products', 'Top produtos em chamados (90 dias)', app(CockpitProductChartService::class)->topByDocumentTypes([CommercialDocumentType::Ticket], 90), 'quantity', [
                'seriesName' => 'Ocorrências',
            ]),
        ];
    }
}
