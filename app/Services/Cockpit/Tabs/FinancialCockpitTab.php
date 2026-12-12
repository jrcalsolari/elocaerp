<?php

namespace App\Services\Cockpit\Tabs;

use App\Enums\FinancialTitleType;
use App\Models\FinancialTitle;
use App\Services\Cockpit\AbstractCockpitTab;
use App\Services\Cockpit\CockpitChartBuilderService;
use App\Services\Cockpit\CockpitFinancialDimensionChartService;
use App\Services\Cockpit\CockpitSparklineService;
use App\Services\Financial\FinancialTitleStatusService;
use App\Services\Financial\FinancialTitleSummaryService;
use Illuminate\Support\Facades\DB;

class FinancialCockpitTab extends AbstractCockpitTab
{
    public function id(): string
    {
        return 'financeiro';
    }

    public function label(): string
    {
        return 'Financeiro';
    }

    public function icon(): string
    {
        return 'coins';
    }

    public function metrics(): array
    {
        if (! $this->tenantReady()) {
            return $this->payload([]);
        }

        $sparklines = app(CockpitSparklineService::class);
        $summaryService = app(FinancialTitleSummaryService::class);

        $receivable = $summaryService->summarize(
            FinancialTitle::query()->where('type', FinancialTitleType::Receivable)
        );
        $payable = $summaryService->summarize(
            FinancialTitle::query()->where('type', FinancialTitleType::Payable)
        );

        $widgets = [
            $this->widget('receivable_overdue', 'Receber — vencidos', $receivable['overdue']['total'], 'money', 'red', 'receivable_overdue', $receivable['overdue']['count'], [
                'sparkline' => $sparklines->overdueReceivableDailyTotals(),
            ]),
            $this->widget('receivable_due_today', 'Receber — hoje', $receivable['due_today']['total'], 'money', 'amber', 'receivable_due_today', $receivable['due_today']['count']),
            $this->widget('receivable_upcoming', 'Receber — a vencer', $receivable['upcoming']['total'], 'money', 'sky', 'receivable_upcoming', $receivable['upcoming']['count']),
            $this->widget('receivable_received', 'Recebidos', $receivable['received']['total'], 'money', 'green', 'receivable_received', $receivable['received']['count']),
            $this->widget('payable_overdue', 'Pagar — vencidos', $payable['overdue']['total'], 'money', 'red', 'payable_overdue', $payable['overdue']['count']),
            $this->widget('payable_due_today', 'Pagar — hoje', $payable['due_today']['total'], 'money', 'amber', 'payable_due_today', $payable['due_today']['count']),
            $this->widget('payable_upcoming', 'Pagar — a vencer', $payable['upcoming']['total'], 'money', 'sky', 'payable_upcoming', $payable['upcoming']['count']),
            $this->widget('payable_received', 'Pagos', $payable['received']['total'], 'money', 'green', 'payable_received', $payable['received']['count']),
        ];

        $sections = [
            ['id' => 'receber'],
            ['id' => 'pagar'],
        ];

        return $this->payload($widgets, $this->buildCharts($receivable, $payable), $sections);
    }

    /**
     * @param  array<string, array{count: int, total: float}>  $receivable
     * @param  array<string, array{count: int, total: float}>  $payable
     * @return array<int, array<string, mixed>>
     */
    private function buildCharts(array $receivable, array $payable): array
    {
        $charts = app(CockpitChartBuilderService::class);
        $titleStatus = app(FinancialTitleStatusService::class);
        $openStatuses = $titleStatus->openForSettlementKeys();
        $settledStatus = $titleStatus->settledStatusKey();
        $months = $charts->monthLabels(6);
        $days14 = $charts->dayLabels(14);

        $receivableOpen = $receivable['overdue']['total'] + $receivable['due_today']['total'] + $receivable['upcoming']['total'];
        $payableOpen = $payable['overdue']['total'] + $payable['due_today']['total'] + $payable['upcoming']['total'];

        $receivable14 = collect(range(13, 0))->map(fn ($offset) => (float) FinancialTitle::query()
            ->where('type', FinancialTitleType::Receivable)
            ->whereIn('status', $openStatuses)
            ->whereDate('due_date', now()->subDays($offset)->toDateString())
            ->sum(DB::raw(FinancialTitle::outstandingBalanceSql())))->all();

        $payable14 = collect(range(13, 0))->map(fn ($offset) => (float) FinancialTitle::query()
            ->where('type', FinancialTitleType::Payable)
            ->whereIn('status', $openStatuses)
            ->whereDate('due_date', now()->subDays($offset)->toDateString())
            ->sum(DB::raw(FinancialTitle::outstandingBalanceSql())))->all();

        $receivedMonthly = $charts->sumByMonth(
            FinancialTitle::query()->where('type', FinancialTitleType::Receivable)->where('status', $settledStatus),
            'amount',
            'due_date',
        );
        $paidMonthly = $charts->sumByMonth(
            FinancialTitle::query()->where('type', FinancialTitleType::Payable)->where('status', $settledStatus),
            'amount',
            'due_date',
        );

        $today = now()->toDateString();

        $receivableAging = [
            (float) FinancialTitle::query()->where('type', FinancialTitleType::Receivable)->whereIn('status', $openStatuses)->whereDate('due_date', '<', now()->subDays(30)->toDateString())->sum(DB::raw(FinancialTitle::outstandingBalanceSql())),
            (float) FinancialTitle::query()->where('type', FinancialTitleType::Receivable)->whereIn('status', $openStatuses)->whereBetween('due_date', [now()->subDays(30)->toDateString(), now()->subDays(1)->toDateString()])->sum(DB::raw(FinancialTitle::outstandingBalanceSql())),
            (float) FinancialTitle::query()->where('type', FinancialTitleType::Receivable)->whereIn('status', $openStatuses)->whereDate('due_date', '>=', $today)->sum(DB::raw(FinancialTitle::outstandingBalanceSql())),
        ];

        $receivedCountMonthly = $charts->countByMonth(
            FinancialTitle::query()->where('type', FinancialTitleType::Receivable)->where('status', $settledStatus),
            'due_date',
        );
        $paidCountMonthly = $charts->countByMonth(
            FinancialTitle::query()->where('type', FinancialTitleType::Payable)->where('status', $settledStatus),
            'due_date',
        );

        return [
            $charts->column('financial_receivable_buckets', 'Contas a receber por situação', ['Vencidos', 'Hoje', 'A vencer', 'Recebidos'], [[
                'name' => 'Valor',
                'data' => [
                    $receivable['overdue']['total'],
                    $receivable['due_today']['total'],
                    $receivable['upcoming']['total'],
                    $receivable['received']['total'],
                ],
            ]], ['height' => 320]),
            $charts->column('financial_payable_buckets', 'Contas a pagar por situação', ['Vencidos', 'Hoje', 'A vencer', 'Pagos'], [[
                'name' => 'Valor',
                'data' => [
                    $payable['overdue']['total'],
                    $payable['due_today']['total'],
                    $payable['upcoming']['total'],
                    $payable['received']['total'],
                ],
            ]], ['height' => 320]),
            $charts->areaspline('financial_due_14d', 'Vencimentos em aberto — 14 dias', $days14, [
                ['name' => 'A receber', 'data' => $receivable14],
                ['name' => 'A pagar', 'data' => $payable14],
            ], ['colSpan' => 2]),
            $charts->column('financial_settled_6m', 'Recebidos e pagos (6 meses)', $months, [
                ['name' => 'Recebidos', 'data' => $receivedMonthly],
                ['name' => 'Pagos', 'data' => $paidMonthly],
            ]),
            $charts->column('financial_overdue_compare', 'Vencidos — comparativo', ['A receber', 'A pagar'], [[
                'name' => 'Valor vencido',
                'data' => [$receivable['overdue']['total'], $payable['overdue']['total']],
            ]]),
            $receivableOpen > 0 || $payableOpen > 0
                ? $charts->donut('financial_receivable_vs_payable', 'Em aberto — receber vs pagar', [
                    ['name' => 'A receber', 'y' => $receivableOpen],
                    ['name' => 'A pagar', 'y' => $payableOpen],
                ])
                : $charts->donut('financial_receivable_vs_payable', 'Em aberto — receber vs pagar', [], ['emptyMessage' => 'Sem títulos em aberto.']),
            $charts->column('financial_receivable_count_buckets', 'Receber — quantidade por situação', ['Vencidos', 'Hoje', 'A vencer', 'Recebidos'], [[
                'name' => 'Títulos',
                'data' => [
                    $receivable['overdue']['count'],
                    $receivable['due_today']['count'],
                    $receivable['upcoming']['count'],
                    $receivable['received']['count'],
                ],
            ]], ['valuePrefix' => '']),
            $charts->column('financial_payable_count_buckets', 'Pagar — quantidade por situação', ['Vencidos', 'Hoje', 'A vencer', 'Pagos'], [[
                'name' => 'Títulos',
                'data' => [
                    $payable['overdue']['count'],
                    $payable['due_today']['count'],
                    $payable['upcoming']['count'],
                    $payable['received']['count'],
                ],
            ]], ['valuePrefix' => '']),
            $charts->bar('financial_receivable_aging', 'A receber — aging', ['+30 dias', '1–30 dias', 'A vencer'], [[
                'name' => 'Valor',
                'data' => $receivableAging,
            ]]),
            $charts->column('financial_settled_count_6m', 'Baixas mensais (6 meses)', $months, [
                ['name' => 'Recebidos', 'data' => $receivedCountMonthly],
                ['name' => 'Pagos', 'data' => $paidCountMonthly],
            ], ['valuePrefix' => '']),
            ...$this->dimensionCharts($charts),
        ];
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function dimensionCharts(CockpitChartBuilderService $charts): array
    {
        $dimensions = app(CockpitFinancialDimensionChartService::class);
        $ccCashFlow = $dimensions->topCostCentersByCashFlow(90);
        $accountCashFlow = $dimensions->topChartOfAccountsByCashFlow(90);

        return [
            $charts->dimensionBar('financial_cost_center_receivable', 'Centro de custo — a receber', $dimensions->topCostCentersByTitles(FinancialTitleType::Receivable, true)),
            $charts->dimensionBar('financial_cost_center_payable', 'Centro de custo — a pagar', $dimensions->topCostCentersByTitles(FinancialTitleType::Payable, true)),
            $charts->dimensionBar('financial_chart_account_receivable', 'Plano de contas — a receber', $dimensions->topChartOfAccountsByTitles(FinancialTitleType::Receivable, true)),
            $charts->dimensionBar('financial_chart_account_payable', 'Plano de contas — a pagar', $dimensions->topChartOfAccountsByTitles(FinancialTitleType::Payable, true)),
            $charts->dimensionInOutColumn('financial_cost_center_cashflow', 'Fluxo por centro de custo (90 dias)', $ccCashFlow),
            $charts->dimensionInOutColumn('financial_chart_account_cashflow', 'Fluxo por plano de contas (90 dias)', $accountCashFlow),
        ];
    }
}
