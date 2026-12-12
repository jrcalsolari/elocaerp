<?php

namespace App\Services\Operation;

use App\Enums\CommercialDocumentType;
use App\Models\CommercialDocument;
use App\Support\Activation\ActivationOperationalScope;
use App\Support\Status\StatusDefinitionJoin;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;

class PurchaseDashboard
{
    private const TREND_DAYS = 14;

    /**
     * @return array{kpis: list<array<string, mixed>>, charts: list<array<string, mixed>>, insights: list<array{title: string, body: string, tone: string}>}
     */
    public function overview(): array
    {
        $open = $this->count($this->purchases()->where('status', 'draft'));
        $progress = $this->count($this->purchases()->where('status', 'pending'));
        $confirmed = $this->count($this->purchases()->where('status', 'approved'));
        $value = (float) $this->purchases()->where('status', '!=', 'cancelled')->sum('total');
        $trend = $this->dailyCounts($this->purchases(), 'created_at');
        $statuses = $this->statusRows($this->purchases(), [
            'draft' => 'Em aberto',
            'pending' => 'Em andamento',
            'approved' => 'Confirmada',
            'cancelled' => 'Cancelada',
        ]);

        return [
            'kpis' => [
                $this->kpi('open', 'Em aberto', $open, 'ainda não iniciadas', 'amber', 'file-lines', $trend, 'status = "draft"'),
                $this->kpi('progress', 'Em andamento', $progress, 'aguardando confirmação', 'sky', 'clock', filter: 'status = "pending"'),
                $this->kpi('confirmed', 'Confirmadas', $confirmed, 'com estoque e financeiro', 'emerald', 'circle-check', filter: 'status = "approved"'),
                $this->kpi('value', 'Valor', round($value, 2), 'em aberto, andamento e confirmadas', 'indigo', 'coins'),
            ],
            'charts' => [
                [
                    'title' => 'Por situação',
                    'subtitle' => 'Compras atuais',
                    'categories' => array_column($statuses, 'label'),
                    'series' => [[
                        'name' => 'Compras',
                        'data' => array_column($statuses, 'total'),
                        'color' => '#6366f1',
                        'type' => 'column',
                    ]],
                    'empty' => 'Nenhuma compra para exibir.',
                ],
                [
                    'title' => 'Novas compras',
                    'subtitle' => 'Últimos 14 dias',
                    'categories' => $this->dayLabels(),
                    'series' => [[
                        'name' => 'Novas compras',
                        'data' => $trend,
                        'color' => '#0ea5e9',
                        'type' => 'column',
                    ]],
                    'empty' => 'Nada no período.',
                ],
            ],
            'insights' => $this->insights($open, $progress, $confirmed, $value),
        ];
    }

    /**
     * @return array{kpis: list<array<string, mixed>>, charts: list<array<string, mixed>>, insights: list<array{title: string, body: string, tone: string}>}
     */
    public function quotes(): array
    {
        $base = $this->documents(CommercialDocumentType::PurchaseQuote);
        $open = $this->count((clone $base)->where('status', 'draft'));
        $pending = $this->count((clone $base)->where('status', 'pending'));
        $approved = $this->count((clone $base)->where('status', 'approved'));
        $finished = $this->count((clone $base)->where('status', 'completed'));
        $trend = $this->dailyCounts(clone $base, 'created_at');
        $statuses = $this->statusRows(clone $base, [
            'draft' => 'Em aberto',
            'pending' => 'Pendente',
            'approved' => 'Aprovada',
            'completed' => 'Finalizada',
            'cancelled' => 'Cancelada',
        ]);

        return [
            'kpis' => [
                $this->kpi('open', 'Em aberto', $open, 'ainda sem envio', 'amber', 'file-lines', $trend, 'status = "draft"'),
                $this->kpi('pending', 'Pendentes', $pending, 'aguardando retorno', 'sky', 'clock', filter: 'status = "pending"'),
                $this->kpi('approved', 'Aprovadas', $approved, 'prontas para virar compra', 'emerald', 'circle-check', filter: 'status = "approved"'),
                $this->kpi('finished', 'Finalizadas', $finished, 'encerradas', 'indigo', 'flag-checkered', filter: 'status = "completed"'),
            ],
            'charts' => [
                [
                    'title' => 'Por situação',
                    'subtitle' => 'Cotações atuais',
                    'categories' => array_column($statuses, 'label'),
                    'series' => [[
                        'name' => 'Cotações',
                        'data' => array_column($statuses, 'total'),
                        'color' => '#6366f1',
                        'type' => 'column',
                    ]],
                    'empty' => 'Nenhuma cotação para exibir.',
                ],
                [
                    'title' => 'Novas cotações',
                    'subtitle' => 'Últimos 14 dias',
                    'categories' => $this->dayLabels(),
                    'series' => [[
                        'name' => 'Novas cotações',
                        'data' => $trend,
                        'color' => '#0ea5e9',
                        'type' => 'column',
                    ]],
                    'empty' => 'Nada no período.',
                ],
            ],
            'insights' => $this->quoteInsights($open, $pending, $approved),
        ];
    }

    /**
     * @return Builder<CommercialDocument>
     */
    private function documents(CommercialDocumentType $type): Builder
    {
        return CommercialDocument::query()->where('type', $type->value);
    }

    /**
     * @return Builder<CommercialDocument>
     */
    private function purchases(): Builder
    {
        return ActivationOperationalScope::commercialDocuments()
            ->where('type', CommercialDocumentType::PurchaseOrder->value);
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
    private function insights(int $open, int $progress, int $confirmed, float $value): array
    {
        $attention = $open + $progress;

        if ($attention === 0 && $confirmed === 0) {
            return [[
                'title' => 'Em dia',
                'body' => 'Nenhuma compra em aberto.',
                'tone' => 'emerald',
            ]];
        }

        $items = [];

        if ($attention > 0) {
            $items[] = [
                'title' => 'Pedem atenção',
                'body' => $attention === 1
                    ? '1 compra está em aberto ou em andamento.'
                    : $attention.' compras estão em aberto ou em andamento.',
                'tone' => 'amber',
            ];
        }

        if ($confirmed > 0) {
            $items[] = [
                'title' => 'Confirmadas',
                'body' => $confirmed === 1
                    ? '1 compra já foi confirmada.'
                    : $confirmed.' compras já foram confirmadas.',
                'tone' => 'emerald',
            ];
        }

        if ($value > 0) {
            $items[] = [
                'title' => 'Em carteira',
                'body' => 'O valor das compras ativas soma '.$this->money($value).'.',
                'tone' => 'sky',
            ];
        }

        return array_slice($items, 0, 3);
    }

    /**
     * @return list<array{title: string, body: string, tone: string}>
     */
    private function quoteInsights(int $open, int $pending, int $approved): array
    {
        $attention = $open + $pending;

        if ($attention === 0 && $approved === 0) {
            return [[
                'title' => 'Em dia',
                'body' => 'Nenhuma cotação em aberto.',
                'tone' => 'emerald',
            ]];
        }

        $items = [];

        if ($attention > 0) {
            $items[] = [
                'title' => 'Pedem atenção',
                'body' => $attention === 1
                    ? '1 cotação está em aberto ou pendente.'
                    : $attention.' cotações estão em aberto ou pendentes.',
                'tone' => 'amber',
            ];
        }

        if ($approved > 0) {
            $items[] = [
                'title' => 'Prontas para compra',
                'body' => $approved === 1
                    ? '1 cotação já foi aprovada.'
                    : $approved.' cotações já foram aprovadas.',
                'tone' => 'emerald',
            ];
        }

        return $items;
    }

    private function money(float $value): string
    {
        return 'R$ '.number_format($value, 2, ',', '.');
    }
}
