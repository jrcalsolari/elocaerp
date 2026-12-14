<?php

namespace App\Services\Cockpit\Tabs;

use App\Services\Ai\Usage\AiUsageReportService;
use App\Services\Cockpit\AbstractCockpitTab;
use App\Services\Cockpit\CockpitChartBuilderService;

/**
 * Consumo de IA da própria empresa: tokens e valores (nunca os textos, restritos aos usuários master).
 */
class AiUsageCockpitTab extends AbstractCockpitTab
{
    public const PERMISSION = 'cockpit.ai_usage';

    public function id(): string
    {
        return 'ia';
    }

    public function label(): string
    {
        return 'Uso de IA';
    }

    public function icon(): string
    {
        return 'wand-magic-sparkles';
    }

    public function metrics(): array
    {
        if (! $this->tenantReady()) {
            return $this->payload([]);
        }

        $reports = app(AiUsageReportService::class);
        $tenantId = (string) tenant('id');
        $month = $reports->dashboard(['period' => 'month', 'tenant_id' => $tenantId]);
        $lastMonth = $reports->dashboard(['period' => 'last_month', 'tenant_id' => $tenantId])['totals'];
        $recent = $reports->dashboard(['period' => '30d', 'tenant_id' => $tenantId]);

        $widgets = [
            $this->widget('ai_tokens_month', 'Tokens de IA no mês', $month['totals']['total_tokens'], 'number', 'violet', null, null, [
                'size' => 'hero',
                'icon' => 'wand-magic-sparkles',
                'sparkline' => array_map(fn (array $day) => $day['total_tokens'], array_slice($recent['daily'], -14)),
            ]),
            $this->widget('ai_cost_month', 'Custo de IA no mês', (float) $month['totals']['cost_brl'], 'money', 'blue', null, null, [
                'size' => 'lg',
                'icon' => 'coins',
            ]),
            $this->widget('ai_calls_month', 'Interações com IA no mês', $month['totals']['calls'], 'number', 'sky', null, null, [
                'size' => 'md',
                'icon' => 'comments',
            ]),
            $this->widget('ai_cost_last_month', 'Custo no mês anterior', (float) $lastMonth['cost_brl'], 'money', 'gray', null, null, [
                'size' => 'md',
                'icon' => 'calendar-days',
            ]),
        ];

        return $this->payload($widgets, $this->charts($recent));
    }

    /**
     * @param  array<string, mixed>  $recent
     * @return array<int, array<string, mixed>>
     */
    private function charts(array $recent): array
    {
        $charts = app(CockpitChartBuilderService::class);
        $days = array_map(fn (array $day) => date('d/m', strtotime($day['date'])), $recent['daily']);

        $reports = app(AiUsageReportService::class);
        $tenantId = (string) tenant('id');
        $monthly = collect(range(5, 0))->map(function (int $offset) use ($reports, $tenantId): array {
            $start = now()->subMonthsNoOverflow($offset)->startOfMonth();

            return $reports->totals($reports->filtered(['tenant_id' => $tenantId])->whereBetween('created_at', [$start, $start->copy()->endOfMonth()]));
        });
        $totals = $recent['totals'];

        return [
            $charts->areaspline('ai_tokens_30d', 'Tokens por dia — 30 dias', $days, [[
                'name' => 'Tokens',
                'data' => array_map(fn (array $day) => $day['total_tokens'], $recent['daily']),
            ]], ['colSpan' => 2, 'valuePrefix' => '']),
            $charts->donut('ai_by_source', 'Onde a IA foi usada (custo)', array_map(fn (array $row) => [
                'name' => $row['label'],
                'y' => round((float) $row['cost_brl'], 4),
            ], $recent['by_source'])),
            $charts->column('ai_cost_30d', 'Custo por dia — 30 dias', $days, [[
                'name' => 'Custo (R$)',
                'data' => array_map(fn (array $day) => round((float) $day['cost_brl'], 4), $recent['daily']),
            ]], ['valueDecimals' => 4]),
            $charts->bar('ai_by_user', 'Consumo por usuário (tokens)', array_column($recent['by_user'], 'label'), [[
                'name' => 'Tokens',
                'data' => array_column($recent['by_user'], 'total_tokens'),
            ]], ['valuePrefix' => '', 'emptyMessage' => 'Nenhum uso de IA no período.']),
            $charts->bar('ai_by_screen', 'Consumo por tela/assistente (tokens)', array_column($recent['by_screen'], 'label'), [[
                'name' => 'Tokens',
                'data' => array_column($recent['by_screen'], 'total_tokens'),
            ]], ['valuePrefix' => '', 'emptyMessage' => 'Nenhum uso de IA no período.']),
            $charts->donut('ai_by_model', 'Custo por modelo de IA', array_map(fn (array $row) => [
                'name' => $row['label'],
                'y' => round((float) $row['cost_brl'], 4),
            ], $recent['by_model'])),
            $charts->column('ai_cost_monthly_6m', 'Custo mensal (6 meses)', $charts->monthLabels(6), [[
                'name' => 'Custo (R$)',
                'data' => $monthly->map(fn (array $month) => round((float) $month['cost_brl'], 4))->all(),
            ]], ['valueDecimals' => 4]),
            $charts->column('ai_token_mix_30d', 'Composição dos tokens — 30 dias', ['Entrada', 'Entrada do cache', 'Saída'], [[
                'name' => 'Tokens',
                'data' => [$totals['input_tokens'], $totals['cached_input_tokens'], $totals['output_tokens']],
            ]], ['valuePrefix' => '', 'valueDecimals' => 0]),
        ];
    }
}
