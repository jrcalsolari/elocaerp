<?php

namespace App\Reports\Engines;

use App\Models\CommercialDocumentItem;
use App\Models\CommercialDocumentParty;
use App\Models\StockBalance;
use App\Reports\Concerns\BuildsReportRows;
use App\Reports\Contracts\ReportEngineInterface;
use App\Reports\ReportDefinition;
use App\Reports\ReportResult;
use App\Reports\Support\ReportColumnRegistry;
use App\Reports\Support\ReportFilters;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class AbcReportEngine implements ReportEngineInterface
{
    use BuildsReportRows;

    public function supports(string $engine): bool
    {
        return $engine === 'abc';
    }

    public function run(ReportDefinition $definition, array $filters, array $visibleColumns = []): ReportResult
    {
        ReportFilters::defaultPeriod($filters);

        $preset = (string) $definition->option('preset', 'abc_produtos');

        return match ($preset) {
            'abc_clientes' => $this->abcClients($definition, $filters, $visibleColumns),
            'abc_estoque' => $this->abcStock($definition, $filters, $visibleColumns),
            default => $this->abcProducts($definition, $filters, $visibleColumns),
        };
    }

    /**
     * @param  array<string, mixed>  $filters
     * @param  array<int, string>  $visibleColumns
     */
    private function abcProducts(ReportDefinition $definition, array $filters, array $visibleColumns): ReportResult
    {
        $columns = ReportColumnRegistry::columnsFor($definition);

        $query = CommercialDocumentItem::query()
            ->select([
                'product_id',
                DB::raw('SUM(commercial_document_items.total) as total_value'),
            ])
            ->join('commercial_documents', 'commercial_documents.id', '=', 'commercial_document_items.commercial_document_id')
            ->join('products', 'products.id', '=', 'commercial_document_items.product_id')
            ->where('commercial_documents.type', 'sale')
            ->whereNull('commercial_documents.deleted_at')
            ->where('products.is_service', false)
            ->groupBy('product_id', 'products.name', 'products.sku');

        if (filled($filters['date_from'] ?? null)) {
            $query->whereDate('commercial_documents.issue_date', '>=', $filters['date_from']);
        }

        if (filled($filters['date_to'] ?? null)) {
            $query->whereDate('commercial_documents.issue_date', '<=', $filters['date_to']);
        }

        $items = $query
            ->addSelect('products.name as product', 'products.sku as sku')
            ->orderByDesc('total_value')
            ->get();

        $rows = $this->applyAbcClassification($items, 'product', 'sku', $filters['abc_class'] ?? null);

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
    private function abcClients(ReportDefinition $definition, array $filters, array $visibleColumns): ReportResult
    {
        $columns = ReportColumnRegistry::columnsFor($definition);

        $query = CommercialDocumentParty::query()
            ->select([
                'partner_id',
                DB::raw('SUM(commercial_documents.total) as total_value'),
            ])
            ->join('commercial_documents', 'commercial_documents.id', '=', 'commercial_document_parties.commercial_document_id')
            ->join('partners', 'partners.id', '=', 'commercial_document_parties.partner_id')
            ->where('commercial_document_parties.role', 'customer')
            ->where('commercial_documents.type', 'sale')
            ->whereNull('commercial_documents.deleted_at')
            ->groupBy('partner_id', 'partners.name', 'partners.document');

        if (filled($filters['date_from'] ?? null)) {
            $query->whereDate('commercial_documents.issue_date', '>=', $filters['date_from']);
        }

        if (filled($filters['date_to'] ?? null)) {
            $query->whereDate('commercial_documents.issue_date', '<=', $filters['date_to']);
        }

        $items = $query
            ->addSelect('partners.name as customer', 'partners.document as document')
            ->orderByDesc('total_value')
            ->get()
            ->map(fn ($row) => (object) [
                'product' => $row->customer,
                'sku' => $row->document,
                'total_value' => $row->total_value,
            ]);

        $classified = $this->applyAbcClassification($items, 'product', 'sku', $filters['abc_class'] ?? null);

        $rows = array_map(fn (array $row) => [
            'rank' => $row['rank'],
            'customer' => $row['product'],
            'document' => $row['sku'],
            'total_value' => $row['total_value'],
            'percent' => $row['percent'],
            'accumulated_percent' => $row['accumulated_percent'],
            'abc_class' => $row['abc_class'],
        ], $classified);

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
    private function abcStock(ReportDefinition $definition, array $filters, array $visibleColumns): ReportResult
    {
        $columns = ReportColumnRegistry::columnsFor($definition);

        $items = StockBalance::query()
            ->select([
                'stock_balances.product_id',
                DB::raw('SUM(stock_balances.quantity) as quantity'),
                DB::raw('SUM(stock_balances.quantity * COALESCE(products.cost_price, 0)) as total_value'),
            ])
            ->join('products', 'products.id', '=', 'stock_balances.product_id')
            ->where('products.is_service', false)
            ->groupBy('stock_balances.product_id', 'products.name', 'products.sku')
            ->having('total_value', '>', 0)
            ->addSelect('products.name as product', 'products.sku as sku')
            ->orderByDesc('total_value')
            ->get()
            ->map(fn ($row) => (object) [
                'product' => $row->product,
                'sku' => $row->sku,
                'quantity' => $row->quantity,
                'total_value' => $row->total_value,
            ]);

        $classified = $this->applyAbcClassification($items, 'product', 'sku', $filters['abc_class'] ?? null);

        $rows = array_map(fn (array $row) => [
            'rank' => $row['rank'],
            'product' => $row['product'],
            'sku' => $row['sku'],
            'quantity' => number_format((float) ($row['quantity'] ?? 0), 4, ',', '.'),
            'total_value' => $row['total_value'],
            'percent' => $row['percent'],
            'accumulated_percent' => $row['accumulated_percent'],
            'abc_class' => $row['abc_class'],
        ], $classified);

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
     * @param  Collection<int, object>  $items
     * @return array<int, array<string, mixed>>
     */
    private function applyAbcClassification($items, string $nameKey, string $codeKey, ?string $classFilter): array
    {
        $grandTotal = (float) $items->sum('total_value');
        if ($grandTotal <= 0) {
            return [];
        }

        $accumulated = 0.0;
        $rows = [];
        $rank = 1;

        foreach ($items as $item) {
            $value = (float) $item->total_value;
            $percent = ($value / $grandTotal) * 100;
            $accumulated += $percent;

            $class = match (true) {
                $accumulated <= 80 => 'A',
                $accumulated <= 95 => 'B',
                default => 'C',
            };

            if ($classFilter !== null && strtoupper($classFilter) !== $class) {
                $rank++;

                continue;
            }

            $rows[] = [
                'rank' => $rank++,
                'product' => $item->{$nameKey} ?? null,
                'sku' => $item->{$codeKey} ?? null,
                'quantity' => $item->quantity ?? null,
                'total_value' => $this->formatMoney($value),
                'percent' => number_format($percent, 2, ',', '.').'%',
                'accumulated_percent' => number_format($accumulated, 2, ',', '.').'%',
                'abc_class' => $class,
            ];
        }

        return $rows;
    }
}
