<?php

namespace App\Services\Operation;

use App\Enums\CommercialDocumentType;
use App\Models\CommercialDocument;
use App\Support\Status\StatusDefinitionJoin;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;

class ServiceOrderDashboard
{
    private const TREND_DAYS = 14;

    /**
     * @return array{kpis: list<array<string, mixed>>, charts: list<array<string, mixed>>, insights: list<array{title: string, body: string, tone: string}>}
     */
    public function overview(): array
    {
        $orders = $this->orders();
        $open = $this->count((clone $orders)->where('status', 'open'));
        $progress = $this->count((clone $orders)->where('status', 'in_progress'));
        $waiting = $this->count((clone $orders)->where('status', 'waiting_parts'));
        $completed = $this->count((clone $orders)->where('status', 'completed'));
        $overdueOpen = $this->count((clone $orders)
            ->where('status', 'open')
            ->whereNotNull('due_at')
            ->where('due_at', '<', now()->startOfDay()));
        $overdue = $this->count((clone $orders)
            ->whereIn('status', ['open', 'in_progress', 'waiting_parts'])
            ->whereNotNull('due_at')
            ->where('due_at', '<', now()->startOfDay()));
        $trend = $this->dailyCounts(clone $orders, 'created_at');
        $openHint = $overdueOpen === 1
            ? '1 com saída vencida'
            : ($overdueOpen > 1 ? $overdueOpen.' com saída vencida' : 'aguardando início');
        $statuses = $this->statusRows(clone $orders, [
            'open' => 'Em aberto',
            'in_progress' => 'Em andamento',
            'waiting_parts' => 'Aguardando peças',
            'completed' => 'Concretizada',
            'cancelled' => 'Cancelada',
        ]);

        return [
            'kpis' => [
                $this->kpi('open', 'Em aberto', $open, $openHint, 'amber', 'file-lines', $trend, 'status = "open"'),
                $this->kpi('progress', 'Em andamento', $progress, 'em execução', 'sky', 'clock', filter: 'status = "in_progress"'),
                $this->kpi('waiting', 'Aguardando peças', $waiting, 'paradas por material', 'indigo', 'boxes-stacked', filter: 'status = "waiting_parts"'),
                $this->kpi('completed', 'Concretizadas', $completed, 'encerradas', 'emerald', 'circle-check', filter: 'status = "completed"'),
            ],
            'charts' => [
                [
                    'title' => 'Por situação',
                    'subtitle' => 'Ordens atuais',
                    'categories' => array_column($statuses, 'label'),
                    'series' => [[
                        'name' => 'Ordens',
                        'data' => array_column($statuses, 'total'),
                        'color' => '#6366f1',
                        'type' => 'column',
                    ]],
                    'empty' => 'Nenhuma ordem de serviço para exibir.',
                ],
                [
                    'title' => 'Novas ordens',
                    'subtitle' => 'Últimos 14 dias',
                    'categories' => $this->dayLabels(),
                    'series' => [[
                        'name' => 'Novas ordens',
                        'data' => $trend,
                        'color' => '#0ea5e9',
                        'type' => 'column',
                    ]],
                    'empty' => 'Nada no período.',
                ],
            ],
            'insights' => $this->insights($open, $progress, $waiting, $completed, $overdue),
        ];
    }

    /**
     * @return Builder<CommercialDocument>
     */
    private function orders(): Builder
    {
        return CommercialDocument::query()->where('type', CommercialDocumentType::ServiceOrder);
    }

    /**
     * @param  list<int>  $sparkline
     * @return array<string, mixed>
     */
    private function kpi(string $key, string $label, int|float $value, string $hint, string $tone, string $icon, array $sparkline = [], string|array|null $filter = null): array
    {
        $kpi = compact('key', 'label', 'value', 'hint', 'tone', 'icon', 'sparkline');

        if ($filter !== null) {
            $kpi['filter'] = $filter;
        }

        return $kpi;
    }

    /**
     * @param  array<string, string>  $labels
     * @return list<array{label: string, total: int}>
     */
    private function statusRows(Builder $query, array $labels): array
    {
        $counts = (clone $query)
            ->selectRaw('status')
            ->selectRaw('COUNT(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status');

        $labels = StatusDefinitionJoin::catalogLabelsForCommercialDocuments($query, $labels);
        $rows = [];

        foreach ($labels as $status => $label) {
            $total = (int) ($counts[$status] ?? 0);

            if ($total === 0) {
                continue;
            }

            $rows[] = ['label' => $label, 'total' => $total];
        }

        return $rows;
    }

    /**
     * @return list<int>
     */
    private function dailyCounts(Builder $query, string $column): array
    {
        $start = now()->startOfDay()->subDays(self::TREND_DAYS - 1);
        $buckets = (clone $query)
            ->where($column, '>=', $start)
            ->selectRaw('DATE('.$column.') as day')
            ->selectRaw('COUNT(*) as total')
            ->groupByRaw('DATE('.$column.')')
            ->get()
            ->keyBy(fn ($row) => Carbon::parse($row->day)->toDateString());

        $counts = [];

        foreach (range(self::TREND_DAYS - 1, 0) as $offset) {
            $date = now()->startOfDay()->subDays($offset)->toDateString();
            $counts[] = (int) ($buckets->get($date)->total ?? 0);
        }

        return $counts;
    }

    /**
     * @return list<string>
     */
    private function dayLabels(): array
    {
        $labels = [];

        foreach (range(self::TREND_DAYS - 1, 0) as $offset) {
            $labels[] = now()->startOfDay()->subDays($offset)->format('d/m');
        }

        return $labels;
    }

    private function count(Builder $query): int
    {
        return (int) $query->count();
    }

    /**
     * @return list<array{title: string, body: string, tone: string}>
     */
    private function insights(int $open, int $progress, int $waiting, int $completed, int $overdue = 0): array
    {
        $attention = $open + $progress + $waiting;

        if ($attention === 0 && $completed === 0) {
            return [[
                'title' => 'Em dia',
                'body' => 'Nenhuma ordem de serviço em aberto.',
                'tone' => 'emerald',
            ]];
        }

        $items = [];

        if ($overdue > 0) {
            $items[] = [
                'title' => 'Saída vencida',
                'body' => $overdue === 1
                    ? '1 ordem em aberto já passou da saída prevista.'
                    : $overdue.' ordens em aberto já passaram da saída prevista.',
                'tone' => 'rose',
            ];
        }

        if ($attention > 0) {
            $items[] = [
                'title' => 'Pedem atenção',
                'body' => $attention === 1
                    ? '1 ordem está em aberto, em andamento ou aguardando peças.'
                    : $attention.' ordens estão em aberto, em andamento ou aguardando peças.',
                'tone' => 'amber',
            ];
        }

        if ($waiting > 0) {
            $items[] = [
                'title' => 'Aguardando peças',
                'body' => $waiting === 1
                    ? '1 ordem está parada por falta de material.'
                    : $waiting.' ordens estão paradas por falta de material.',
                'tone' => 'indigo',
            ];
        }

        if ($completed > 0) {
            $items[] = [
                'title' => 'Concretizadas',
                'body' => $completed === 1
                    ? '1 ordem já foi concretizada.'
                    : $completed.' ordens já foram concretizadas.',
                'tone' => 'emerald',
            ];
        }

        return array_slice($items, 0, 3);
    }
}
