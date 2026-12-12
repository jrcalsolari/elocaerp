<?php

namespace App\Services\Fiscal;

use App\Enums\EntityType;
use App\Models\BillingCycle;
use App\Models\StatusDefinition;
use App\Support\Fiscal\BillingCycleListQuery;
use Illuminate\Support\Carbon;

class BillingDashboard
{
    public function __construct(
        private readonly BillingCycleSummaryService $summary,
    ) {}

    /**
     * @return array{kpis: list<array<string, mixed>>, charts: list<array<string, mixed>>, insights: list<array<string, string>>}
     */
    public function overview(?string $month = null): array
    {
        $month ??= now()->format('Y-m');
        $summary = $this->summary->summarize(BillingCycleListQuery::base(), $month);
        $pending = (int) ($summary['pending']['count'] ?? 0);
        $today = (int) ($summary['generate_today']['count'] ?? 0);
        $inMonth = (int) ($summary['generate_month']['count'] ?? 0);
        $invoiced = (int) ($summary['invoiced']['count'] ?? 0);
        $blocked = (int) ($summary['blocked']['count'] ?? 0);
        $trend = $this->dailyCounts();
        $todayDate = now()->toDateString();
        $monthStart = Carbon::parse($month.'-01')->startOfMonth()->toDateString();
        $monthEnd = Carbon::parse($month.'-01')->endOfMonth()->toDateString();

        return [
            'kpis' => [
                $this->kpi('pending', 'Pendentes', $pending, 'prontos para faturar', 'amber', 'clock', $trend, 'status = "pending" AND billable = true'),
                $this->kpi('today', 'A gerar hoje', $today, 'com geração hoje', 'rose', 'calendar-day', filter: 'status = "pending" AND billable = true AND generate_date = "'.$todayDate.'"'),
                $this->kpi('month', 'A gerar no mês', $inMonth, 'no mês do calendário', 'sky', 'calendar', filter: 'status = "pending" AND billable = true AND generate_date BETWEEN ("'.$monthStart.'", "'.$monthEnd.'")'),
                $this->kpi('invoiced', 'Faturados', $invoiced, 'já geraram título', 'emerald', 'file-invoice-dollar', filter: 'status = "invoiced"'),
            ],
            'charts' => $this->charts($trend),
            'insights' => $this->insights($pending, $today, $blocked),
        ];
    }

    /**
     * @param  list<int>  $sparkline
     * @return array<string, mixed>
     */
    private function kpi(string $key, string $label, int $value, string $hint, string $tone, string $icon, array $sparkline = [], string|array|null $filter = null): array
    {
        $kpi = [
            'key' => $key,
            'label' => $label,
            'value' => $value,
            'hint' => $hint,
            'tone' => $tone,
            'icon' => $icon,
            'sparkline' => $sparkline,
        ];

        if ($filter !== null) {
            $kpi['filter'] = $filter;
        }

        return $kpi;
    }

    /**
     * @param  list<int>  $trend
     * @return list<array<string, mixed>>
     */
    private function charts(array $trend): array
    {
        $labels = [
            'pending' => 'Pendente',
            'invoiced' => 'Faturado',
            'cancelled' => 'Cancelado',
        ];
        $registered = StatusDefinition::query()
            ->where('entity_type', EntityType::BillingCycle->value)
            ->whereIn('key', array_keys($labels))
            ->pluck('label', 'key');

        foreach ($labels as $key => $label) {
            $labels[$key] = (string) ($registered[$key] ?? $label);
        }

        $counts = BillingCycle::query()
            ->selectRaw('status, COUNT(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status');

        $categories = [];
        $data = [];

        foreach ($labels as $status => $label) {
            $total = (int) ($counts[$status] ?? 0);

            if ($total === 0) {
                continue;
            }

            $categories[] = $label;
            $data[] = $total;
        }

        return [
            [
                'title' => 'Por situação',
                'subtitle' => 'Ciclos atuais',
                'categories' => $categories,
                'series' => $categories === [] ? [] : [[
                    'name' => 'Ciclos',
                    'data' => $data,
                    'color' => '#6366f1',
                    'type' => 'column',
                ]],
                'empty' => 'Nenhum ciclo para exibir.',
            ],
            [
                'title' => 'Novos ciclos',
                'subtitle' => 'Últimos 14 dias',
                'categories' => $this->dayLabels(),
                'series' => [[
                    'name' => 'Novos ciclos',
                    'data' => $trend,
                    'color' => '#0ea5e9',
                    'type' => 'column',
                ]],
                'empty' => 'Nenhum ciclo nos últimos 14 dias.',
            ],
        ];
    }

    /**
     * @return list<array{title: string, body: string, tone: string}>
     */
    private function insights(int $pending, int $today, int $blocked): array
    {
        $items = [];

        if ($today > 0) {
            $items[] = [
                'title' => 'A gerar hoje',
                'body' => $today === 1
                    ? '1 ciclo pode ser faturado hoje.'
                    : "{$today} ciclos podem ser faturados hoje.",
                'tone' => 'rose',
            ];
        }

        if ($blocked > 0) {
            $items[] = [
                'title' => 'Bloqueados',
                'body' => $blocked === 1
                    ? '1 ciclo pendente não está faturável.'
                    : "{$blocked} ciclos pendentes não estão faturáveis.",
                'tone' => 'amber',
            ];
        }

        if ($pending > 0) {
            $items[] = [
                'title' => 'Pedem atenção',
                'body' => $pending === 1
                    ? '1 ciclo está pronto para faturar.'
                    : "{$pending} ciclos estão prontos para faturar.",
                'tone' => 'sky',
            ];
        }

        if ($items === []) {
            $items[] = [
                'title' => 'Em dia',
                'body' => 'Nenhum ciclo pendente para faturar.',
                'tone' => 'emerald',
            ];
        }

        return array_slice($items, 0, 3);
    }

    /**
     * @return list<int>
     */
    private function dailyCounts(): array
    {
        $start = now()->startOfDay()->subDays(13);
        $rows = BillingCycle::query()
            ->where('created_at', '>=', $start)
            ->selectRaw('DATE(created_at) as day, COUNT(*) as total')
            ->groupBy('day')
            ->pluck('total', 'day');

        $counts = [];

        for ($index = 0; $index < 14; $index++) {
            $day = $start->copy()->addDays($index)->toDateString();
            $counts[] = (int) ($rows[$day] ?? 0);
        }

        return $counts;
    }

    /**
     * @return list<string>
     */
    private function dayLabels(): array
    {
        $start = now()->startOfDay()->subDays(13);
        $labels = [];

        for ($index = 0; $index < 14; $index++) {
            $labels[] = Carbon::parse($start)->addDays($index)->format('d/m');
        }

        return $labels;
    }
}
