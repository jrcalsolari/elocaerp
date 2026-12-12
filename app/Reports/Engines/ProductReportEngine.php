<?php

namespace App\Reports\Engines;

use App\Models\Product;
use App\Models\StockBalance;
use App\Reports\Concerns\BuildsReportRows;
use App\Reports\Contracts\ReportEngineInterface;
use App\Reports\ReportDefinition;
use App\Reports\ReportResult;
use App\Reports\Support\ReportColumnRegistry;
use App\Services\Tql\SimpleFieldQlService;
use App\Support\Tql\ProductTqlFields;
use Illuminate\Database\Eloquent\Builder;

class ProductReportEngine implements ReportEngineInterface
{
    use BuildsReportRows;

    public function __construct(private readonly SimpleFieldQlService $tql) {}

    public function supports(string $engine): bool
    {
        return $engine === 'product';
    }

    public function run(ReportDefinition $definition, array $filters, array $visibleColumns = []): ReportResult
    {
        $isService = (bool) $definition->option('is_service', false);
        $columns = ReportColumnRegistry::columnsFor($definition);
        if ($columns === []) {
            $columns = $this->columns($isService);
        }
        $query = Product::query()
            ->with(['category:id,name', 'ncm:id,code,description', 'defaultTaxGroup:id,name'])
            ->where('is_service', $isService);

        if (filled($filters['name'] ?? null)) {
            $query->where('name', 'like', '%'.$filters['name'].'%');
        }

        if (filled($filters['code'] ?? null)) {
            $query->where(function (Builder $q) use ($filters) {
                $q->where('sku', 'like', '%'.$filters['code'].'%')
                    ->orWhere('gtin', 'like', '%'.$filters['code'].'%');
            });
        }

        if (filled($filters['category_id'] ?? null)) {
            $query->where('category_id', $filters['category_id']);
        }

        if (($filters['active'] ?? null) !== null && $filters['active'] !== '') {
            $status = filter_var($filters['active'], FILTER_VALIDATE_BOOLEAN) ? 'active' : 'inactive';
            $query->where('status', $status);
        }

        if (($filters['status'] ?? []) !== []) {
            $query->whereIn('status', $filters['status']);
        }

        $this->tql->applySafely($query, $filters['tql'] ?? '', ProductTqlFields::definitions());

        $this->applyReportQuerySort($query, $definition, $filters, 'name', 'asc');

        $products = $query->limit((int) ($filters['per_page'] ?? 200))->get();

        $stockByProduct = [];
        if (! $isService) {
            $stockByProduct = StockBalance::query()
                ->selectRaw('product_id, SUM(quantity) as total_qty')
                ->whereIn('product_id', $products->pluck('id'))
                ->groupBy('product_id')
                ->pluck('total_qty', 'product_id')
                ->all();
        }

        $labels = ProductTqlFields::labels();

        $rows = $products->map(function (Product $product) use ($stockByProduct, $isService, $labels) {
            $row = [
                'sku' => $product->sku,
                'name' => $product->name,
                'description' => (string) ($product->description ?? ''),
                'gtin' => $product->gtin,
                'cost_price' => $this->formatMoney($product->cost_price),
                'sale_price' => $this->formatMoney($product->sale_price),
                'ncm' => $product->ncm?->code,
                'cest' => $product->cest,
                'category' => $product->category?->name,
                'default_tax_group' => $product->defaultTaxGroup?->name,
                'stock' => $isService ? null : number_format((float) ($stockByProduct[$product->id] ?? 0), 4, ',', '.'),
                'unit' => $product->sale_unit ?? $product->unit,
                'control_mode' => $product->control_mode?->label() ?? '',
                'status' => $product->status === 'active' ? 'Ativo' : 'Inativo',
                'tracks_stock' => $product->tracks_stock ? 'Sim' : 'Não',
                'pdv_enabled' => $product->pdv_enabled ? 'Sim' : 'Não',
                'stock_min' => $product->stock_min !== null
                    ? number_format((float) $product->stock_min, 4, ',', '.')
                    : '',
                'stock_max' => $product->stock_max !== null
                    ? number_format((float) $product->stock_max, 4, ',', '.')
                    : '',
                'is_service' => $product->is_service ? 'Sim' : 'Não',
                'created_at' => $product->created_at?->format('d/m/Y H:i') ?? '',
            ];

            foreach (array_keys($labels) as $key) {
                if (! array_key_exists($key, $row)) {
                    $row[$key] = (string) ($product->getAttribute($key) ?? '');
                }
            }

            return $row;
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
     * @return array<int, array{key: string, label: string, default?: bool}>
     */
    private function columns(bool $isService): array
    {
        $cols = [
            ['key' => 'sku', 'label' => 'Cód. interno', 'default' => true],
            ['key' => 'name', 'label' => 'Nome', 'default' => true],
            ['key' => 'gtin', 'label' => 'Código de barras', 'default' => true],
            ['key' => 'cost_price', 'label' => 'Custo', 'default' => ! $isService],
            ['key' => 'sale_price', 'label' => 'Vr. varejo', 'default' => true],
            ['key' => 'ncm', 'label' => 'NCM'],
            ['key' => 'cest', 'label' => 'CEST'],
            ['key' => 'category', 'label' => 'Grupo'],
            ['key' => 'stock', 'label' => 'Estoque'],
            ['key' => 'unit', 'label' => 'Und. saída'],
            ['key' => 'status', 'label' => 'Situação'],
        ];

        if ($isService) {
            return array_values(array_filter($cols, fn (array $c) => $c['key'] !== 'stock'));
        }

        return $cols;
    }
}
