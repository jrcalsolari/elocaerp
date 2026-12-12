<?php

namespace App\Reports\Engines;

use App\Models\OperationalCommitment;
use App\Models\Partner;
use App\Reports\Concerns\BuildsReportRows;
use App\Reports\Contracts\ReportEngineInterface;
use App\Reports\ReportDefinition;
use App\Reports\ReportResult;
use App\Reports\Support\ReportColumnComposer;
use App\Reports\Support\ReportColumnRegistry;
use App\Reports\Support\ReportFilters;

class CommitmentReportEngine implements ReportEngineInterface
{
    use BuildsReportRows;

    public function supports(string $engine): bool
    {
        return $engine === 'commitment';
    }

    public function run(ReportDefinition $definition, array $filters, array $visibleColumns = []): ReportResult
    {
        ReportFilters::defaultPeriod($filters);

        $columns = ReportColumnRegistry::columnsFor($definition);
        if ($columns === []) {
            $columns = ReportColumnComposer::catalogFor($definition);
        }

        $requireAsset = (bool) $definition->option('require_asset', false);

        $query = OperationalCommitment::query()
            ->with([
                'document.branch:id,name',
                'document.parties.partner' => fn ($q) => $q->with(Partner::listEagerLoads()),
                'document:id,number,branch_id',
                'product:id,name,sku',
                'asset:id,serial_number,asset_tag',
            ]);

        if ($requireAsset) {
            $query->whereNotNull('asset_id');
        }

        if (filled($filters['date_from'] ?? null)) {
            $query->whereDate('start_date', '>=', $filters['date_from']);
        }

        if (filled($filters['date_to'] ?? null)) {
            $query->whereDate('start_date', '<=', $filters['date_to']);
        }

        if (($filters['status'] ?? []) !== []) {
            $query->whereIn('status', $filters['status']);
        }

        if (filled($filters['product_id'] ?? null)) {
            $query->where('reservation_product_id', $filters['product_id']);
        }

        $totalRows = (clone $query)->count();

        $this->applyReportQuerySort($query, $definition, $filters, 'start_date', 'desc');

        $commitments = $query->limit((int) ($filters['per_page'] ?? 200))->get();

        $rows = $commitments->map(function (OperationalCommitment $commitment) {
            $document = $commitment->document;
            $customer = $document?->parties->firstWhere('role', 'customer')?->partner;
            $assetLabel = $commitment->asset?->serial_number
                ?: $commitment->asset?->asset_tag;

            return [
                'rental_number' => $commitment->document?->number,
                'product' => $commitment->product?->name ?? $commitment->product?->sku,
                'asset' => $assetLabel,
                'asset_serial' => (string) ($commitment->asset?->serial_number ?? ''),
                'asset_tag' => (string) ($commitment->asset?->asset_tag ?? ''),
                'customer' => (string) ($customer?->name ?? ''),
                'branch' => (string) ($document?->branch?->name ?? ''),
                'start_date' => $this->formatDate($commitment->start_date),
                'end_date' => $this->formatDate($commitment->end_date),
                'quantity' => number_format((float) $commitment->quantity, 4, ',', '.'),
                'status' => $commitment->status,
                'commitment_type' => $commitment->commitment_type?->label() ?? $commitment->commitment_type,
            ];
        })->all();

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
}
