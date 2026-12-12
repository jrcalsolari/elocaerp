<?php

namespace App\Services\Stock;

use App\Models\StockBalance;
use App\Models\StockMovement;
use App\Models\Warehouse;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

class StockPositionDashboard
{
    private const TREND_DAYS = 14;

    /**
     * Painel da posição de estoque: totais, composição por depósito e fluxo de 14 dias.
     *
     * @return array{
     *     kpis: list<array<string, mixed>>,
     *     warehouses: array{categories: list<string>, available: list<float>, reserved: list<float>},
     *     movements: array{categories: list<string>, inbound: list<float>, outbound: list<float>},
     *     insights: list<array{title: string, body: string, tone: string}>
     * }
     */
    public function build(): array
    {
        $rows = StockBalance::query()
            ->forSaleQuantity()
            ->selectRaw('warehouse_id')
            ->selectRaw('COUNT(*) as positions')
            ->selectRaw('COALESCE(SUM(quantity), 0) as quantity')
            ->selectRaw('COALESCE(SUM(reserved_quantity), 0) as reserved')
            ->selectRaw('SUM(CASE WHEN quantity <= 0 THEN 1 ELSE 0 END) as zero_positions')
            ->selectRaw('SUM(CASE WHEN reserved_quantity > 0 THEN 1 ELSE 0 END) as reserved_positions')
            ->selectRaw('SUM(CASE WHEN (quantity - reserved_quantity) > 0 THEN 1 ELSE 0 END) as available_positions')
            ->groupBy('warehouse_id')
            ->get();

        $warehouses = Warehouse::query()
            ->whereIn('id', $rows->pluck('warehouse_id'))
            ->get(['id', 'name'])
            ->keyBy('id');

        $byWarehouse = $rows
            ->map(function (StockBalance $row) use ($warehouses) {
                $quantity = round((float) $row->quantity, 4);
                $reserved = round((float) $row->reserved, 4);

                return [
                    'label' => $warehouses->get($row->warehouse_id)?->name ?: 'Depósito',
                    'quantity' => $quantity,
                    'reserved' => $reserved,
                    'available' => round($quantity - $reserved, 4),
                    'positions' => (int) $row->positions,
                    'zero' => (int) $row->zero_positions,
                    'reserved_positions' => (int) $row->reserved_positions,
                    'available_positions' => (int) $row->available_positions,
                ];
            })
            ->sortByDesc('available')
            ->values();

        $quantity = round((float) $byWarehouse->sum('quantity'), 4);
        $reserved = round((float) $byWarehouse->sum('reserved'), 4);
        $available = round($quantity - $reserved, 4);
        $positions = (int) $byWarehouse->sum('positions');
        $zero = (int) $byWarehouse->sum('zero');
        $reservedPositions = (int) $byWarehouse->sum('reserved_positions');
        $availablePositions = (int) $byWarehouse->sum('available_positions');

        $chartWarehouses = $byWarehouse->take(8)->values();
        $trend = $this->movementTrend();
        $movementCount = (int) array_sum($trend['counts']);

        return [
            'kpis' => [
                [
                    'key' => 'quantity',
                    'label' => 'Saldo',
                    'value' => $quantity,
                    'hint' => $this->countLabel($positions, 'posição', 'posições'),
                    'tone' => 'indigo',
                    'icon' => 'boxes-stacked',
                    'sparkline' => $chartWarehouses->pluck('quantity')->all(),
                ],
                [
                    'key' => 'available',
                    'label' => 'Disponível',
                    'value' => $available,
                    'hint' => $availablePositions > 0
                        ? $this->countLabel($availablePositions, 'posição com saldo', 'posições com saldo')
                        : 'nenhuma posição com saldo',
                    'tone' => 'emerald',
                    'icon' => 'circle-check',
                    'sparkline' => $chartWarehouses->pluck('available')->all(),
                ],
                [
                    'key' => 'reserved',
                    'label' => 'Reservado',
                    'value' => $reserved,
                    'hint' => $reservedPositions > 0
                        ? $this->countLabel($reservedPositions, 'posição com reserva', 'posições com reserva')
                        : 'sem reservas',
                    'tone' => 'amber',
                    'icon' => 'lock',
                    'sparkline' => $chartWarehouses->pluck('reserved')->all(),
                ],
                [
                    'key' => 'movements',
                    'label' => 'Movimentações',
                    'value' => $movementCount,
                    'hint' => 'últimos 14 dias',
                    'tone' => 'sky',
                    'icon' => 'arrows-left-right',
                    'sparkline' => $trend['counts'],
                ],
            ],
            'warehouses' => [
                'categories' => $chartWarehouses->pluck('label')->all(),
                'available' => $chartWarehouses->pluck('available')->all(),
                'reserved' => $chartWarehouses->pluck('reserved')->all(),
            ],
            'movements' => [
                'categories' => $trend['categories'],
                'inbound' => $trend['inbound'],
                'outbound' => $trend['outbound'],
            ],
            'insights' => $this->insights($available, $reserved, $zero, $reservedPositions, $movementCount, $byWarehouse),
        ];
    }

    /**
     * @return array{categories: list<string>, inbound: list<float>, outbound: list<float>, counts: list<int>}
     */
    private function movementTrend(): array
    {
        $start = now()->startOfDay()->subDays(self::TREND_DAYS - 1);

        $buckets = StockMovement::query()
            ->where('created_at', '>=', $start)
            ->selectRaw('DATE(created_at) as day')
            ->selectRaw('SUM(CASE WHEN quantity > 0 THEN quantity ELSE 0 END) as inbound')
            ->selectRaw('SUM(CASE WHEN quantity < 0 THEN ABS(quantity) ELSE 0 END) as outbound')
            ->selectRaw('COUNT(*) as movements')
            ->groupByRaw('DATE(created_at)')
            ->get()
            ->keyBy(fn (StockMovement $row) => Carbon::parse($row->day)->toDateString());

        $categories = [];
        $inbound = [];
        $outbound = [];
        $counts = [];

        foreach (range(self::TREND_DAYS - 1, 0) as $offset) {
            $date = now()->startOfDay()->subDays($offset);
            $bucket = $buckets->get($date->toDateString());

            $categories[] = $date->format('d/m');
            $inbound[] = round((float) ($bucket->inbound ?? 0), 4);
            $outbound[] = round((float) ($bucket->outbound ?? 0), 4);
            $counts[] = (int) ($bucket->movements ?? 0);
        }

        return compact('categories', 'inbound', 'outbound', 'counts');
    }

    /**
     * @param  Collection<int, array<string, mixed>>  $byWarehouse
     * @return list<array{title: string, body: string, tone: string}>
     */
    private function insights(
        float $available,
        float $reserved,
        int $zero,
        int $reservedPositions,
        int $movementCount,
        Collection $byWarehouse,
    ): array {
        $items = [];

        if ($zero > 0) {
            $items[] = [
                'title' => 'Saldo zerado',
                'body' => $this->countLabel($zero, 'posição está zerada ou negativa.', 'posições estão zeradas ou negativas.'),
                'tone' => 'rose',
            ];
        }

        $top = $byWarehouse->first();

        if ($top && $available > 0 && $byWarehouse->count() > 1) {
            $share = ((float) $top['available'] / $available) * 100;

            if ($share >= 60) {
                $items[] = [
                    'title' => (string) $top['label'],
                    'body' => 'Concentra '.$this->formatShare($share).'% do saldo disponível.',
                    'tone' => 'sky',
                ];
            }
        }

        if ($reserved > 0) {
            $items[] = [
                'title' => 'Reservas',
                'body' => $this->formatQty($reserved).' em reserva em '.$this->countLabel($reservedPositions, 'posição', 'posições').'.',
                'tone' => 'amber',
            ];
        } elseif ($movementCount > 0) {
            $items[] = [
                'title' => 'Movimentação',
                'body' => $this->countLabel($movementCount, 'movimentação nos últimos 14 dias.', 'movimentações nos últimos 14 dias.'),
                'tone' => 'emerald',
            ];
        }

        if ($items === []) {
            $items[] = [
                'title' => 'Posição estável',
                'body' => $byWarehouse->isEmpty()
                    ? 'Nenhum saldo registrado. Use ajuste ou transferência para movimentar.'
                    : 'Nenhum saldo zerado e nenhuma reserva em aberto.',
                'tone' => 'emerald',
            ];
        }

        return array_slice($items, 0, 3);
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
