<?php

namespace App\Services\Stock;

use App\Enums\StockMovementType;
use App\Models\StockMovement;
use App\Models\Warehouse;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

class StockLedgerDashboard
{
    private const TREND_DAYS = 14;

    /**
     * Painel do ledger: volume, tipos e fluxo dos últimos 14 dias.
     *
     * @return array{kpis: list<array<string, mixed>>, charts: list<array<string, mixed>>, insights: list<array{title: string, body: string, tone: string}>}
     */
    public function movements(): array
    {
        $trend = $this->dailyTrend();
        $byType = $this->totalsByType();
        $movementCount = (int) $byType->sum('total');
        $inbound = round((float) $byType->sum('inbound'), 4);
        $outbound = round((float) $byType->sum('outbound'), 4);
        $transfers = (int) $byType
            ->filter(fn (array $row) => in_array($row['type'], [
                StockMovementType::TransferIn->value,
                StockMovementType::TransferOut->value,
            ], true))
            ->sum('total');

        $typeChart = $byType
            ->sortByDesc('total')
            ->values();

        return [
            'kpis' => [
                [
                    'key' => 'movements',
                    'label' => 'Movimentações',
                    'value' => $movementCount,
                    'hint' => 'últimos 14 dias',
                    'tone' => 'sky',
                    'icon' => 'arrows-left-right',
                    'sparkline' => $trend['counts'],
                ],
                [
                    'key' => 'inbound',
                    'label' => 'Entradas',
                    'value' => $inbound,
                    'hint' => 'quantidade que entrou',
                    'tone' => 'emerald',
                    'icon' => 'arrow-down',
                    'sparkline' => $trend['inbound'],
                ],
                [
                    'key' => 'outbound',
                    'label' => 'Saídas',
                    'value' => $outbound,
                    'hint' => 'quantidade que saiu',
                    'tone' => 'rose',
                    'icon' => 'arrow-up',
                    'sparkline' => $trend['outbound'],
                ],
                [
                    'key' => 'transfers',
                    'label' => 'Transferências',
                    'value' => $transfers,
                    'hint' => 'entradas e saídas entre depósitos',
                    'tone' => 'indigo',
                    'icon' => 'right-left',
                    'sparkline' => $trend['transfers'],
                ],
            ],
            'charts' => [
                [
                    'title' => 'Por tipo',
                    'subtitle' => 'Quantidade de lançamentos — 14 dias',
                    'categories' => $typeChart->map(fn (array $row) => $this->typeLabel($row['type']))->all(),
                    'series' => [
                        [
                            'name' => 'Lançamentos',
                            'data' => $typeChart->pluck('total')->map(fn ($value) => (int) $value)->all(),
                            'color' => '#6366f1',
                            'type' => 'column',
                        ],
                    ],
                    'empty' => 'Nenhuma movimentação no período.',
                ],
                [
                    'title' => 'Entradas e saídas',
                    'subtitle' => 'Quantidades movimentadas — 14 dias',
                    'categories' => $trend['categories'],
                    'series' => [
                        ['name' => 'Entradas', 'data' => $trend['inbound'], 'color' => '#6366f1', 'type' => 'column'],
                        ['name' => 'Saídas', 'data' => $trend['outbound'], 'color' => '#f43f5e', 'type' => 'spline'],
                    ],
                    'empty' => 'Nenhuma quantidade no período.',
                ],
            ],
            'insights' => $this->movementInsights($inbound, $outbound, $movementCount, $typeChart),
        ];
    }

    /**
     * Painel das transferências: volume, rotas e ritmo dos últimos 14 dias.
     *
     * @return array{kpis: list<array<string, mixed>>, charts: list<array<string, mixed>>, insights: list<array{title: string, body: string, tone: string}>}
     */
    public function transfers(): array
    {
        $start = now()->startOfDay()->subDays(self::TREND_DAYS - 1);
        $rows = StockMovement::query()
            ->transfers()
            ->where('created_at', '>=', $start)
            ->selectRaw('warehouse_id')
            ->selectRaw('destination_warehouse_id')
            ->selectRaw('DATE(created_at) as day')
            ->selectRaw('COUNT(*) as transfers')
            ->selectRaw('COALESCE(SUM(ABS(quantity)), 0) as quantity')
            ->groupBy('warehouse_id', 'destination_warehouse_id')
            ->groupByRaw('DATE(created_at)')
            ->get();

        $warehouseIds = $rows->pluck('warehouse_id')
            ->merge($rows->pluck('destination_warehouse_id'))
            ->filter()
            ->unique()
            ->values();
        $warehouses = Warehouse::query()
            ->whereIn('id', $warehouseIds)
            ->get(['id', 'name'])
            ->keyBy('id');

        $quantity = round((float) $rows->sum('quantity'), 4);
        $count = (int) $rows->sum('transfers');
        $routes = $rows
            ->groupBy(fn (StockMovement $row) => $row->warehouse_id.'|'.$row->destination_warehouse_id)
            ->count();
        $destinations = $rows->pluck('destination_warehouse_id')->filter()->unique()->count();

        $byDay = $rows->groupBy(fn (StockMovement $row) => Carbon::parse($row->day)->toDateString());
        $categories = [];
        $dailyCounts = [];
        $dailyQty = [];

        foreach (range(self::TREND_DAYS - 1, 0) as $offset) {
            $date = now()->startOfDay()->subDays($offset);
            $bucket = $byDay->get($date->toDateString(), collect());
            $categories[] = $date->format('d/m');
            $dailyCounts[] = (int) $bucket->sum('transfers');
            $dailyQty[] = round((float) $bucket->sum('quantity'), 4);
        }

        $routeChart = $rows
            ->groupBy(fn (StockMovement $row) => $row->warehouse_id.'|'.$row->destination_warehouse_id)
            ->map(function (Collection $group) use ($warehouses) {
                /** @var StockMovement $first */
                $first = $group->first();
                $from = $warehouses->get($first->warehouse_id)?->name ?: 'Origem';
                $to = $warehouses->get($first->destination_warehouse_id)?->name ?: 'Destino';

                return [
                    'label' => $from.' → '.$to,
                    'quantity' => round((float) $group->sum('quantity'), 4),
                ];
            })
            ->sortByDesc('quantity')
            ->take(8)
            ->values();

        return [
            'kpis' => [
                [
                    'key' => 'transfers',
                    'label' => 'Transferências',
                    'value' => $count,
                    'hint' => 'últimos 14 dias',
                    'tone' => 'indigo',
                    'icon' => 'right-left',
                    'sparkline' => $dailyCounts,
                ],
                [
                    'key' => 'quantity',
                    'label' => 'Quantidade',
                    'value' => $quantity,
                    'hint' => 'volume movimentado',
                    'tone' => 'sky',
                    'icon' => 'boxes-stacked',
                    'sparkline' => $dailyQty,
                ],
                [
                    'key' => 'routes',
                    'label' => 'Rotas',
                    'value' => $routes,
                    'hint' => $routes === 1 ? 'par origem e destino' : 'pares origem e destino',
                    'tone' => 'emerald',
                    'icon' => 'map',
                    'sparkline' => $dailyCounts,
                ],
                [
                    'key' => 'destinations',
                    'label' => 'Destinos',
                    'value' => $destinations,
                    'hint' => $destinations === 1 ? 'depósito recebeu' : 'depósitos receberam',
                    'tone' => 'amber',
                    'icon' => 'warehouse',
                    'sparkline' => [],
                ],
            ],
            'charts' => [
                [
                    'title' => 'Volume por rota',
                    'subtitle' => 'Quantidade transferida — 14 dias',
                    'categories' => $routeChart->pluck('label')->all(),
                    'series' => [
                        [
                            'name' => 'Quantidade',
                            'data' => $routeChart->pluck('quantity')->all(),
                            'color' => '#0ea5e9',
                            'type' => 'column',
                        ],
                    ],
                    'empty' => 'Nenhuma rota no período.',
                ],
                [
                    'title' => 'Transferências por dia',
                    'subtitle' => 'Lançamentos — 14 dias',
                    'categories' => $categories,
                    'series' => [
                        ['name' => 'Transferências', 'data' => $dailyCounts, 'color' => '#6366f1', 'type' => 'column'],
                        ['name' => 'Quantidade', 'data' => $dailyQty, 'color' => '#0ea5e9', 'type' => 'spline'],
                    ],
                    'empty' => 'Nenhuma transferência no período.',
                ],
            ],
            'insights' => $this->transferInsights($count, $quantity, $routeChart),
        ];
    }

    /**
     * @return array{categories: list<string>, inbound: list<float>, outbound: list<float>, counts: list<int>, transfers: list<int>}
     */
    private function dailyTrend(): array
    {
        $start = now()->startOfDay()->subDays(self::TREND_DAYS - 1);
        $transferOut = StockMovementType::TransferOut->value;
        $transferIn = StockMovementType::TransferIn->value;

        $buckets = StockMovement::query()
            ->where('created_at', '>=', $start)
            ->selectRaw('DATE(created_at) as day')
            ->selectRaw('SUM(CASE WHEN quantity > 0 THEN quantity ELSE 0 END) as inbound')
            ->selectRaw('SUM(CASE WHEN quantity < 0 THEN ABS(quantity) ELSE 0 END) as outbound')
            ->selectRaw('COUNT(*) as movements')
            ->selectRaw('SUM(CASE WHEN type IN (?, ?) THEN 1 ELSE 0 END) as transfers', [$transferOut, $transferIn])
            ->groupByRaw('DATE(created_at)')
            ->get()
            ->keyBy(fn (StockMovement $row) => Carbon::parse($row->day)->toDateString());

        $categories = [];
        $inbound = [];
        $outbound = [];
        $counts = [];
        $transfers = [];

        foreach (range(self::TREND_DAYS - 1, 0) as $offset) {
            $date = now()->startOfDay()->subDays($offset);
            $bucket = $buckets->get($date->toDateString());

            $categories[] = $date->format('d/m');
            $inbound[] = round((float) ($bucket->inbound ?? 0), 4);
            $outbound[] = round((float) ($bucket->outbound ?? 0), 4);
            $counts[] = (int) ($bucket->movements ?? 0);
            $transfers[] = (int) ($bucket->transfers ?? 0);
        }

        return compact('categories', 'inbound', 'outbound', 'counts', 'transfers');
    }

    /**
     * @return Collection<int, array{type: string, total: int, inbound: float, outbound: float}>
     */
    private function totalsByType(): Collection
    {
        $start = now()->startOfDay()->subDays(self::TREND_DAYS - 1);

        return StockMovement::query()
            ->where('created_at', '>=', $start)
            ->selectRaw('type')
            ->selectRaw('COUNT(*) as total')
            ->selectRaw('SUM(CASE WHEN quantity > 0 THEN quantity ELSE 0 END) as inbound')
            ->selectRaw('SUM(CASE WHEN quantity < 0 THEN ABS(quantity) ELSE 0 END) as outbound')
            ->groupBy('type')
            ->get()
            ->map(fn (StockMovement $row) => [
                'type' => $row->type instanceof StockMovementType ? $row->type->value : (string) $row->type,
                'total' => (int) $row->total,
                'inbound' => round((float) $row->inbound, 4),
                'outbound' => round((float) $row->outbound, 4),
            ])
            ->values();
    }

    /**
     * @param  Collection<int, array{type: string, total: int, inbound: float, outbound: float}>  $byType
     * @return list<array{title: string, body: string, tone: string}>
     */
    private function movementInsights(float $inbound, float $outbound, int $movementCount, Collection $byType): array
    {
        if ($movementCount === 0) {
            return [[
                'title' => 'Sem movimento',
                'body' => 'Nenhum lançamento nos últimos 14 dias.',
                'tone' => 'sky',
            ]];
        }

        $items = [];
        $net = round($inbound - $outbound, 4);

        if ($net > 0) {
            $items[] = [
                'title' => 'Saldo subiu',
                'body' => $this->netQuantityBody($net),
                'tone' => 'emerald',
            ];
        } elseif ($net < 0) {
            $items[] = [
                'title' => 'Saldo caiu',
                'body' => $this->netQuantityBody($net),
                'tone' => 'rose',
            ];
        }

        $top = $byType->sortByDesc('total')->first();

        if ($top) {
            $items[] = [
                'title' => $this->typeLabel($top['type']),
                'body' => 'Tipo mais frequente: '.$this->countLabel((int) $top['total'], 'lançamento', 'lançamentos').'.',
                'tone' => 'indigo',
            ];
        }

        $items[] = [
            'title' => 'Período',
            'body' => $this->countLabel($movementCount, 'movimentação nos últimos 14 dias.', 'movimentações nos últimos 14 dias.'),
            'tone' => 'sky',
        ];

        return array_slice($items, 0, 3);
    }

    /**
     * @param  Collection<int, array{label: string, quantity: float}>  $routes
     * @return list<array{title: string, body: string, tone: string}>
     */
    private function transferInsights(int $count, float $quantity, Collection $routes): array
    {
        if ($count === 0) {
            return [[
                'title' => 'Sem transferências',
                'body' => 'Nenhuma transferência nos últimos 14 dias.',
                'tone' => 'sky',
            ]];
        }

        $items = [[
            'title' => 'Volume',
            'body' => $this->formatQty($quantity).' em '.$this->countLabel($count, 'transferência', 'transferências').'.',
            'tone' => 'indigo',
        ]];

        $top = $routes->first();

        if ($top && $quantity > 0 && $routes->count() > 1) {
            $share = ((float) $top['quantity'] / $quantity) * 100;

            if ($share >= 40) {
                $items[] = [
                    'title' => (string) $top['label'],
                    'body' => 'Concentra '.$this->formatShare($share).'% da quantidade transferida.',
                    'tone' => 'sky',
                ];
            }
        }

        return array_slice($items, 0, 3);
    }

    private function typeLabel(string $type): string
    {
        return StockMovementType::tryFrom($type)?->label() ?? $type;
    }

    private function netQuantityBody(float $net): string
    {
        $quantity = $this->formatQty(abs($net));
        $singular = abs(abs($net) - 1) < 0.0001;

        if ($net > 0) {
            return $singular
                ? 'Entrou '.$quantity.' a mais do que saiu.'
                : 'Entraram '.$quantity.' a mais do que saíram.';
        }

        return $singular
            ? 'Saiu '.$quantity.' a mais do que entrou.'
            : 'Saíram '.$quantity.' a mais do que entraram.';
    }

    private function countLabel(int $count, string $singular, string $plural): string
    {
        return $count === 1 ? '1 '.$singular : $count.' '.$plural;
    }

    private function formatShare(float $share): string
    {
        $rounded = round($share, 1);

        if (abs($rounded - round($rounded)) < 0.001) {
            return (string) (int) round($rounded);
        }

        return number_format($rounded, 1, ',', '.');
    }

    private function formatQty(float $value): string
    {
        $decimals = abs($value - round($value)) < 0.0001 ? 0 : 2;

        return number_format($value, $decimals, ',', '.');
    }
}
