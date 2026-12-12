<?php

namespace App\Services\Cockpit\Tabs;

use App\Enums\StockMovementType;
use App\Models\StockBalance;
use App\Models\StockMovement;
use App\Services\Cockpit\AbstractCockpitTab;
use App\Services\Cockpit\CockpitChartBuilderService;
use App\Services\Cockpit\CockpitProductChartService;
use App\Services\Cockpit\CockpitSparklineService;

class StockCockpitTab extends AbstractCockpitTab
{
    public function id(): string
    {
        return 'estoque';
    }

    public function label(): string
    {
        return 'Estoque';
    }

    public function icon(): string
    {
        return 'warehouse';
    }

    public function metrics(): array
    {
        if (! $this->tenantReady()) {
            return $this->payload([]);
        }

        $sparklines = app(CockpitSparklineService::class);

        $zeroOrNegative = StockBalance::query()
            ->forSaleQuantity()
            ->where('quantity', '<=', 0)
            ->count();

        $withReserved = StockBalance::query()
            ->forSaleQuantity()
            ->where('reserved_quantity', '>', 0)
            ->count();

        $recentMovements = StockMovement::query()
            ->where('created_at', '>=', now()->subDays(7))
            ->count();

        $widgets = [
            $this->widget('stock_zero', 'Saldo zerado/negativo', $zeroOrNegative, 'number', 'red', 'stock_zero', null, [
                'size' => 'hero',
                'icon' => 'warehouse',
            ]),
            $this->widget('stock_reserved', 'Com reserva', $withReserved, 'number', 'amber', 'stock_reserved', null, [
                'size' => 'md',
                'icon' => 'lock',
            ]),
            $this->widget('stock_movements_week', 'Movimentações (7 dias)', $recentMovements, 'number', 'sky', 'stock_movements_week', null, [
                'size' => 'md',
                'icon' => 'arrows-left-right',
                'sparkline' => $sparklines->stockMovementsDailyCounts(),
            ]),
        ];

        return $this->payload($widgets, $this->buildCharts());
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function buildCharts(): array
    {
        $charts = app(CockpitChartBuilderService::class);
        $days7 = $charts->dayLabels(7);
        $days14 = $charts->dayLabels(14);

        $zeroByWarehouse = StockBalance::query()
            ->forSaleQuantity()
            ->where('quantity', '<=', 0)
            ->join('warehouses', 'warehouses.id', '=', 'stock_balances.warehouse_id')
            ->selectRaw('warehouses.name, count(*) as total')
            ->groupBy('warehouses.name')
            ->orderByDesc('total')
            ->limit(8)
            ->get()
            ->map(fn ($row) => ['name' => $row->name, 'total' => (int) $row->total])
            ->all();

        $reservedByWarehouse = StockBalance::query()
            ->forSaleQuantity()
            ->where('reserved_quantity', '>', 0)
            ->join('warehouses', 'warehouses.id', '=', 'stock_balances.warehouse_id')
            ->selectRaw('warehouses.name, count(*) as total')
            ->groupBy('warehouses.name')
            ->orderByDesc('total')
            ->limit(8)
            ->get()
            ->map(fn ($row) => ['name' => $row->name, 'total' => (int) $row->total])
            ->all();

        $movementCounts7 = collect(range(6, 0))->map(fn ($offset) => StockMovement::query()
            ->whereDate('created_at', now()->subDays($offset)->toDateString())
            ->count())->all();

        $movementCounts14 = collect(range(13, 0))->map(fn ($offset) => StockMovement::query()
            ->whereDate('created_at', now()->subDays($offset)->toDateString())
            ->count())->all();

        $typeCounts = StockMovement::query()
            ->where('created_at', '>=', now()->subDays(30))
            ->selectRaw('type, count(*) as total')
            ->groupBy('type')
            ->pluck('total', 'type');

        $months = $charts->monthLabels(6);
        $movementsMonthly = $charts->countByMonth(StockMovement::query());

        $entries14 = $charts->countByDay(
            StockMovement::query()->where('type', StockMovementType::Entry),
        );
        $exits14 = $charts->countByDay(
            StockMovement::query()->where('type', StockMovementType::Exit),
        );

        $transfers14 = $charts->countByDay(
            StockMovement::query()->whereIn('type', [StockMovementType::TransferIn, StockMovementType::TransferOut]),
        );

        return [
            $charts->bar('stock_zero_by_warehouse', 'Saldo zerado por depósito', collect($zeroByWarehouse)->pluck('name')->all(), [[
                'name' => 'Itens',
                'data' => collect($zeroByWarehouse)->pluck('total')->all(),
            ]], ['emptyMessage' => 'Nenhum saldo zerado ou negativo.', 'valuePrefix' => '']),
            $charts->bar('stock_reserved_by_warehouse', 'Reservas por depósito', collect($reservedByWarehouse)->pluck('name')->all(), [[
                'name' => 'Itens reservados',
                'data' => collect($reservedByWarehouse)->pluck('total')->all(),
            ]], ['emptyMessage' => 'Nenhuma reserva ativa.', 'valuePrefix' => '']),
            $charts->areaspline('stock_movements_7d', 'Movimentações — 7 dias', $days7, [[
                'name' => 'Movimentações',
                'data' => $movementCounts7,
            ]], ['valuePrefix' => '']),
            $charts->areaspline('stock_movements_14d', 'Movimentações — 14 dias', $days14, [[
                'name' => 'Movimentações',
                'data' => $movementCounts14,
            ]], ['colSpan' => 2, 'valuePrefix' => '']),
            $charts->donut('stock_movement_types', 'Movimentos por tipo (30 dias)', $charts->pluckGroupedDonut($typeCounts, function ($type) {
                $enum = StockMovementType::tryFrom($type);

                return $enum?->label() ?? ucfirst(str_replace('_', ' ', (string) $type));
            })),
            $charts->column('stock_movements_monthly_6m', 'Movimentações mensais (6 meses)', $months, [[
                'name' => 'Movimentações',
                'data' => $movementsMonthly,
            ]], ['valuePrefix' => '']),
            $charts->column('stock_entry_exit_14d', 'Entradas vs saídas — 14 dias', $days14, [
                ['name' => 'Entradas', 'data' => $entries14],
                ['name' => 'Saídas', 'data' => $exits14],
            ], ['valuePrefix' => '']),
            $charts->areaspline('stock_transfers_14d', 'Transferências — 14 dias', $days14, [[
                'name' => 'Transferências',
                'data' => $transfers14,
            ]], ['valuePrefix' => '']),
            $charts->productBar('stock_top_moved_products', 'Top produtos movimentados (30 dias)', app(CockpitProductChartService::class)->topByStockMovements(30), 'quantity', [
                'seriesName' => 'Movimentações',
            ]),
            $charts->productBar('stock_top_zero_products', 'Produtos com saldo zerado', app(CockpitProductChartService::class)->topZeroStockProducts(), 'total', [
                'seriesName' => 'Saldo',
                'emptyMessage' => 'Nenhum produto com saldo zerado.',
            ]),
            $charts->productBar('stock_top_reserved_products', 'Produtos mais reservados', app(CockpitProductChartService::class)->topReservedProducts(), 'quantity', [
                'seriesName' => 'Reservado',
                'emptyMessage' => 'Nenhuma reserva ativa.',
            ]),
        ];
    }
}
