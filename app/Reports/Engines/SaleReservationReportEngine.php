<?php

namespace App\Reports\Engines;

use App\Enums\CommercialDocumentStatus;
use App\Enums\CommercialDocumentType;
use App\Enums\StockMovementTrack;
use App\Enums\StockMovementType;
use App\Models\CommercialDocument;
use App\Models\CommercialDocumentItem;
use App\Models\Partner;
use App\Models\StockMovement;
use App\Reports\Concerns\BuildsReportRows;
use App\Reports\Contracts\ReportEngineInterface;
use App\Reports\ReportDefinition;
use App\Reports\ReportResult;
use App\Reports\Support\ReportColumnRegistry;
use App\Reports\Support\ReportFilters;
use Illuminate\Database\Eloquent\Builder;

class SaleReservationReportEngine implements ReportEngineInterface
{
    use BuildsReportRows;

    public function supports(string $engine): bool
    {
        return $engine === 'sale_reservation';
    }

    public function run(ReportDefinition $definition, array $filters, array $visibleColumns = []): ReportResult
    {
        ReportFilters::defaultPeriod($filters);

        $columns = ReportColumnRegistry::columnsFor($definition);

        $query = CommercialDocumentItem::query()
            ->with([
                'product:id,name,sku',
                'document.branch:id,name',
                'document.warehouse:id,name',
                'document.parties.partner' => fn ($q) => $q->with(Partner::listEagerLoads()),
            ])
            ->where(function (Builder $q) {
                $q->where('reserved_quantity', '>', 0)
                    ->orWhere('shortage_quantity', '>', 0);
            })
            ->whereHas('document', function (Builder $q) use ($filters) {
                $q->where('type', CommercialDocumentType::Sale)
                    ->where('status', '!=', CommercialDocumentStatus::Cancelled->value)
                    ->whereNull('pdv_session_id');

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
            })
            ->whereHas('product', fn (Builder $q) => $q->where('is_service', false));

        if (filled($filters['product_id'] ?? null)) {
            $query->where('product_id', $filters['product_id']);
        }

        $this->applyReportQuerySort($query, $definition, $filters, 'shortage_quantity', 'desc');

        $items = $query->limit((int) ($filters['per_page'] ?? 200))->get();

        $rows = $items
            ->reject(fn (CommercialDocumentItem $item) => StockMovement::query()
                ->where('reference_type', CommercialDocument::class)
                ->where('reference_id', $item->commercial_document_id)
                ->where('product_id', $item->product_id)
                ->where('track', StockMovementTrack::Sale)
                ->where('type', StockMovementType::Exit)
                ->exists())
            ->map(function (CommercialDocumentItem $item) {
                $customer = $item->document?->parties
                    ?->first(fn ($party) => in_array($party->role, ['customer', 'client'], true));

                return [
                    'branch' => $item->document?->branch?->name,
                    'warehouse' => $item->document?->warehouse?->name,
                    'sku' => $item->product?->sku,
                    'product' => $item->product?->name,
                    'document_number' => $item->document?->number,
                    'customer' => $customer?->partner?->name,
                    'quantity' => number_format((float) $item->quantity, 4, ',', '.'),
                    'reserved' => number_format((float) $item->reserved_quantity, 4, ',', '.'),
                    'shortage' => number_format((float) $item->shortage_quantity, 4, ',', '.'),
                ];
            })
            ->values()
            ->all();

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
