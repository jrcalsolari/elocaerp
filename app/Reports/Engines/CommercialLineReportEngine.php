<?php

namespace App\Reports\Engines;

use App\Models\CommercialDocumentItem;
use App\Models\Partner;
use App\Reports\Concerns\BuildsReportRows;
use App\Reports\Contracts\ReportEngineInterface;
use App\Reports\ReportDefinition;
use App\Reports\ReportResult;
use App\Reports\Support\ReportColumnRegistry;
use App\Reports\Support\ReportFilters;
use App\Support\Export\CommercialLineListExportColumns;
use Illuminate\Database\Eloquent\Builder;

class CommercialLineReportEngine implements ReportEngineInterface
{
    use BuildsReportRows;

    public function supports(string $engine): bool
    {
        return $engine === 'commercial_line';
    }

    public function run(ReportDefinition $definition, array $filters, array $visibleColumns = []): ReportResult
    {
        ReportFilters::defaultPeriod($filters);

        $documentTypes = $definition->option('document_types', ['sale']);
        $itemType = (string) $definition->option('item_type', 'product');
        $requireAsset = (bool) $definition->option('require_asset', false);

        $catalog = ReportColumnRegistry::columnsFor($definition);
        if ($catalog === []) {
            $catalog = CommercialLineListExportColumns::definitions();
        }

        $query = CommercialDocumentItem::query()
            ->with([
                'product:id,name,sku,unit,is_service,category_id,cost_price,sale_price,status,description',
                'product.category:id,name',
                'document.branch:id,name',
                'document.warehouse:id,name',
                'document.salesChannel:id,name',
                'document.parties.partner' => fn ($q) => $q->with(Partner::listEagerLoads()),
            ])
            ->whereHas('document', function (Builder $q) use ($documentTypes, $filters) {
                $q->whereIn('type', $documentTypes);
                if (filled($filters['date_from'] ?? null)) {
                    $q->whereDate('issue_date', '>=', $filters['date_from']);
                }
                if (filled($filters['date_to'] ?? null)) {
                    $q->whereDate('issue_date', '<=', $filters['date_to']);
                }
                if (($filters['branch_ids'] ?? []) !== []) {
                    $q->whereIn('branch_id', $filters['branch_ids']);
                } elseif (filled($filters['branch_id'] ?? null)) {
                    $q->where('branch_id', $filters['branch_id']);
                }
                if (($filters['status'] ?? []) !== []) {
                    $q->whereIn('status', $filters['status']);
                }
            });

        if ($itemType === 'product') {
            $query->whereHas('product', fn (Builder $q) => $q->where('is_service', false));
        } else {
            $query->whereHas('product', fn (Builder $q) => $q->where('is_service', true));
        }

        if ($requireAsset) {
            $query->whereHas('document.commitments', fn (Builder $q) => $q->whereNotNull('asset_id'));
        }

        if (filled($filters['product_id'] ?? null)) {
            $query->where('product_id', $filters['product_id']);
        }

        if (filled($filters['category_id'] ?? null)) {
            $query->whereHas('product', fn (Builder $q) => $q->where('category_id', $filters['category_id']));
        }

        if (filled($filters['partner_id'] ?? null)) {
            $query->whereHas('document.parties', fn (Builder $q) => $q
                ->where('role', 'customer')
                ->where('partner_id', $filters['partner_id']));
        }

        $totalRows = (clone $query)->count();
        $totalValue = (float) (clone $query)->sum('total');

        $this->applyReportQuerySort($query, $definition, $filters, 'total', 'desc');

        $items = $query->limit((int) ($filters['per_page'] ?? 200))->get();

        $catalogKeys = $this->catalogColumnKeys($catalog);

        $rows = $items->map(
            fn (CommercialDocumentItem $item) => CommercialLineListExportColumns::mapRow($item, $catalogKeys),
        )->all();

        return $this->buildReportResult(
            $definition,
            $catalog,
            $visibleColumns,
            $rows,
            [
                'count' => $totalRows,
                'total_value' => $this->formatMoney($totalValue),
            ],
            $filters,
            ['totalRows' => $totalRows],
        );
    }
}
