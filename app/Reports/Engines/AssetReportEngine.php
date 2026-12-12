<?php

namespace App\Reports\Engines;

use App\Enums\AssetStatus;
use App\Models\Asset;
use App\Reports\Concerns\BuildsReportRows;
use App\Reports\Contracts\ReportEngineInterface;
use App\Reports\ReportDefinition;
use App\Reports\ReportResult;
use App\Reports\Support\ReportColumnRegistry;
use App\Reports\Support\ReportEntityContext;
use App\Services\Tql\SimpleFieldQlService;
use App\Support\CustomField\EntityCustomFieldColumns;
use App\Support\Tql\AssetTqlFields;
use App\Support\Tql\TqlRelationValues;
use Illuminate\Database\Eloquent\Builder;

class AssetReportEngine implements ReportEngineInterface
{
    use BuildsReportRows;

    public function __construct(private readonly SimpleFieldQlService $tql) {}

    public function supports(string $engine): bool
    {
        return $engine === 'asset';
    }

    public function run(ReportDefinition $definition, array $filters, array $visibleColumns = []): ReportResult
    {
        $columns = ReportColumnRegistry::columnsFor($definition);
        if ($columns === []) {
            $columns = $this->defaultColumns();
        }

        $context = ReportEntityContext::forDefinition($definition);
        $customFields = app(EntityCustomFieldColumns::class);
        $tqlFields = TqlRelationValues::enrichAssetFields(
            $customFields->tqlFields($context['entity'], AssetTqlFields::definitions(), $context['scope']),
        );

        $query = Asset::query()->with([
            'product:id,name,sku,category_id',
            'product.category:id,name',
            'warehouse:id,name',
            'branch:id,name',
        ]);

        if (filled($filters['serial_number'] ?? null)) {
            $term = (string) $filters['serial_number'];
            $query->where(function (Builder $q) use ($term) {
                $q->where('serial_number', 'like', '%'.$term.'%')
                    ->orWhere('asset_tag', 'like', '%'.$term.'%');
            });
        }

        if (($filters['status'] ?? []) !== []) {
            $query->whereIn('status', $filters['status']);
        }

        $this->tql->applySafely($query, $filters['tql'] ?? '', $tqlFields);

        $totalRows = (clone $query)->count();

        $this->applyReportQuerySort($query, $definition, $filters, 'serial_number', 'asc');

        $assets = $query
            ->limit((int) ($filters['per_page'] ?? 200))
            ->get();

        $catalogKeys = $this->catalogColumnKeys($columns);
        $rows = $assets->map(fn (Asset $asset) => $this->mapAssetRow($asset, $catalogKeys, $customFields))->all();

        return $this->buildReportResult(
            $definition,
            $columns,
            $visibleColumns,
            $rows,
            ['count' => $totalRows],
            $filters,
            ['totalRows' => $totalRows],
        );
    }

    /**
     * @param  list<string>  $keys
     * @return array<string, mixed>
     */
    private function mapAssetRow(Asset $asset, array $keys, EntityCustomFieldColumns $customFields): array
    {
        $status = $asset->status instanceof AssetStatus
            ? $asset->status->label()
            : (string) $asset->status;

        $base = [
            'product' => $asset->product?->name,
            'product_sku' => $asset->product?->sku,
            'category' => $asset->product?->category?->name,
            'serial_number' => $asset->serial_number,
            'asset_tag' => $asset->asset_tag,
            'manufacturer' => $asset->manufacturer,
            'model' => $asset->model,
            'status' => $status,
            'warehouse' => $asset->warehouse?->name,
            'branch' => $asset->branch?->name,
            'created_at' => $this->formatDateTime($asset->created_at),
        ];

        $row = [];
        foreach ($keys as $key) {
            if (str_starts_with($key, 'cf_')) {
                $row[$key] = $customFields->mapCell($asset->custom_fields, $key);
            } else {
                $row[$key] = $base[$key] ?? null;
            }
        }

        return $row;
    }

    /**
     * @return array<int, array{key: string, label: string, default?: bool}>
     */
    private function defaultColumns(): array
    {
        $labels = AssetTqlFields::labels();

        return [
            ['key' => 'product', 'label' => 'Equipamento', 'default' => true],
            ['key' => 'serial_number', 'label' => $labels['serial_number'], 'default' => true],
            ['key' => 'asset_tag', 'label' => $labels['asset_tag'], 'default' => true],
            ['key' => 'status', 'label' => $labels['status'], 'default' => true],
            ['key' => 'branch', 'label' => $labels['branch'], 'default' => true],
            ['key' => 'warehouse', 'label' => $labels['warehouse']],
            ['key' => 'manufacturer', 'label' => 'Fabricante'],
            ['key' => 'model', 'label' => 'Modelo'],
            ['key' => 'created_at', 'label' => $labels['created_at']],
        ];
    }
}
