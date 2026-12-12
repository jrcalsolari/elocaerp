<?php

namespace App\Reports\Engines;

use App\Enums\StockMovementType;
use App\Models\Product;
use App\Models\StockBalance;
use App\Models\StockMovement;
use App\Reports\Concerns\BuildsReportRows;
use App\Reports\Contracts\ReportEngineInterface;
use App\Reports\ReportDefinition;
use App\Reports\ReportResult;
use App\Reports\Support\ReportColumnRegistry;
use App\Reports\Support\ReportFilters;
use App\Services\Stock\SaleStockReservationService;
use Illuminate\Database\Eloquent\Builder;

class StockReportEngine implements ReportEngineInterface
{
    use BuildsReportRows;

    public function supports(string $engine): bool
    {
        return $engine === 'stock';
    }

    public function run(ReportDefinition $definition, array $filters, array $visibleColumns = []): ReportResult
    {
        $preset = (string) $definition->option('preset', 'saldo');

        return match ($preset) {
            'inventario' => $this->inventory($definition, $filters, $visibleColumns),
            'movimentacoes' => $this->movements($definition, $filters, $visibleColumns, false),
            'transferencias' => $this->movements($definition, $filters, $visibleColumns, true),
            default => $this->currentBalance($definition, $filters, $visibleColumns),
        };
    }

    /**
     * @param  array<string, mixed>  $filters
     * @param  array<int, string>  $visibleColumns
     */
    private function movements(ReportDefinition $definition, array $filters, array $visibleColumns, bool $transfersOnly): ReportResult
    {
        ReportFilters::defaultPeriod($filters);

        $columns = ReportColumnRegistry::columnsFor($definition);

        $query = StockMovement::query()
            ->with([
                'product:id,sku,name',
                'warehouse:id,name,branch_id',
                'warehouse.branch:id,name',
                'destinationWarehouse:id,name',
                'branch:id,name',
            ]);

        $this->applyDateRange($query, $filters, 'created_at');

        if ($transfersOnly) {
            $query->whereIn('type', [StockMovementType::TransferIn, StockMovementType::TransferOut]);
        }

        if (($filters['branch_ids'] ?? []) !== []) {
            $query->whereIn('branch_id', $filters['branch_ids']);
        } elseif (filled($filters['branch_id'] ?? null)) {
            $query->where('branch_id', $filters['branch_id']);
        }

        $this->applyReportQuerySort($query, $definition, $filters, 'created_at', 'desc');

        $movements = $query->limit((int) ($filters['per_page'] ?? 200))->get();

        $rows = $movements->map(function (StockMovement $movement) {
            $type = $movement->type;

            return [
                'date' => $this->formatDateTime($movement->created_at),
                'branch' => $movement->branch?->name ?? $movement->warehouse?->branch?->name,
                'warehouse' => $movement->warehouse?->name,
                'destination_warehouse' => $movement->destinationWarehouse?->name,
                'sku' => $movement->product?->sku,
                'product' => $movement->product?->name,
                'type' => $type instanceof StockMovementType ? $type->label() : $type,
                'quantity' => number_format((float) $movement->quantity, 4, ',', '.'),
                'balance_after' => number_format((float) $movement->balance_after, 4, ',', '.'),
                'notes' => $movement->notes,
            ];
        })->all();

        return $this->buildReportResult(
            $definition,
            $columns,
            $visibleColumns,
            $rows,
            ['count' => count($rows)],
            $filters,
        );
    }

    /**
     * @param  array<string, mixed>  $filters
     * @param  array<int, string>  $visibleColumns
     */
    private function currentBalance(ReportDefinition $definition, array $filters, array $visibleColumns): ReportResult
    {
        $columns = ReportColumnRegistry::columnsFor($definition);

        $query = StockBalance::query()
            ->with([
                'product:id,sku,name,status,category_id',
                'product.category:id,name',
                'warehouse:id,name,branch_id',
                'warehouse.branch:id,name',
            ])
            ->whereHas('product', fn (Builder $q) => $q->where('tracks_stock', true)->where('is_service', false));

        if (filled($filters['product_id'] ?? null)) {
            $query->where('product_id', $filters['product_id']);
        }

        if (filled($filters['category_id'] ?? null)) {
            $query->whereHas('product', fn (Builder $q) => $q->where('category_id', $filters['category_id']));
        }

        if (($filters['branch_ids'] ?? []) !== []) {
            $query->whereHas('warehouse', fn (Builder $q) => $q->whereIn('branch_id', $filters['branch_ids']));
        } elseif (filled($filters['branch_id'] ?? null)) {
            $query->whereHas('warehouse', fn (Builder $q) => $q->where('branch_id', $filters['branch_id']));
        }

        $this->applyReportQuerySort($query, $definition, $filters, 'quantity', 'desc');

        $balances = $query->limit((int) ($filters['per_page'] ?? 200))->get();

        $shortageTotals = app(SaleStockReservationService::class)->openShortageTotalsByProductWarehouse();

        $rows = $balances->map(function (StockBalance $balance) use ($shortageTotals) {
            $available = (float) $balance->quantity - (float) $balance->reserved_quantity;
            $shortageKey = $balance->product_id.'|'.$balance->warehouse_id;
            $shortage = (float) ($shortageTotals[$shortageKey] ?? 0);

            return [
                'branch' => $balance->warehouse?->branch?->name,
                'warehouse' => $balance->warehouse?->name,
                'sku' => $balance->product?->sku,
                'product' => $balance->product?->name,
                'category' => $balance->product?->category?->name,
                'quantity' => number_format((float) $balance->quantity, 4, ',', '.'),
                'reserved' => number_format((float) $balance->reserved_quantity, 4, ',', '.'),
                'shortage' => number_format($shortage, 4, ',', '.'),
                'available' => number_format($available, 4, ',', '.'),
                'status' => $balance->product?->status === 'active' ? 'Ativo' : 'Inativo',
            ];
        })->all();

        return $this->buildReportResult(
            $definition,
            $columns,
            $visibleColumns,
            $rows,
            ['count' => count($rows)],
            $filters,
        );
    }

    /**
     * @param  array<string, mixed>  $filters
     * @param  array<int, string>  $visibleColumns
     */
    private function inventory(ReportDefinition $definition, array $filters, array $visibleColumns): ReportResult
    {
        ReportFilters::defaultPeriod($filters);

        $columns = ReportColumnRegistry::columnsFor($definition);
        $asOf = $filters['date_to'] ?? now()->toDateString();

        $products = Product::query()
            ->where('tracks_stock', true)
            ->where('is_service', false)
            ->when(filled($filters['product_id'] ?? null), fn (Builder $q) => $q->where('id', $filters['product_id']))
            ->orderBy('name')
            ->limit((int) ($filters['per_page'] ?? 200))
            ->get();

        $rows = [];

        foreach ($products as $product) {
            $movementQuery = StockMovement::query()
                ->with(['warehouse:id,name,branch_id', 'warehouse.branch:id,name'])
                ->where('product_id', $product->id)
                ->whereDate('created_at', '<=', $asOf);

            if (($filters['branch_ids'] ?? []) !== []) {
                $movementQuery->whereIn('branch_id', $filters['branch_ids']);
            }

            $lastMovements = $movementQuery
                ->orderByDesc('created_at')
                ->get()
                ->groupBy('warehouse_id');

            foreach ($lastMovements as $warehouseId => $movements) {
                $last = $movements->first();
                $rows[] = [
                    'branch' => $last?->warehouse?->branch?->name,
                    'warehouse' => $last?->warehouse?->name,
                    'sku' => $product->sku,
                    'product' => $product->name,
                    'quantity' => number_format((float) ($last?->balance_after ?? 0), 4, ',', '.'),
                    'as_of' => $this->formatDate($asOf),
                ];
            }
        }

        return $this->buildReportResult(
            $definition,
            $columns,
            $visibleColumns,
            $rows,
            ['count' => count($rows)],
            $filters,
        );
    }
}
