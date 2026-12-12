<?php

namespace App\Reports\Engines;

use App\Models\CommercialDocument;
use App\Models\CommercialDocumentItem;
use App\Reports\Concerns\BuildsReportRows;
use App\Reports\Contracts\ReportEngineInterface;
use App\Reports\ReportDefinition;
use App\Reports\ReportResult;
use App\Reports\Support\ReportColumnRegistry;
use App\Reports\Support\ReportFilters;
use Illuminate\Database\Eloquent\Builder;

class CommissionReportEngine implements ReportEngineInterface
{
    use BuildsReportRows;

    public function supports(string $engine): bool
    {
        return $engine === 'commission';
    }

    public function run(ReportDefinition $definition, array $filters, array $visibleColumns = []): ReportResult
    {
        ReportFilters::defaultPeriod($filters);

        $preset = (string) $definition->option('preset', 'comissao_venda');

        return match ($preset) {
            'comissao_produto' => $this->lineCommission($definition, $filters, $visibleColumns, false),
            'comissao_servico' => $this->lineCommission($definition, $filters, $visibleColumns, true),
            'comissao_os_vendedor', 'comissao_os_tecnico' => $this->documentCommission($definition, $filters, $visibleColumns, 'service_order', $preset),
            'comissao_contrato' => $this->documentCommission($definition, $filters, $visibleColumns, 'rental', $preset),
            'comissao_financeiro' => $this->documentCommission($definition, $filters, $visibleColumns, 'sale', $preset),
            default => $this->documentCommission($definition, $filters, $visibleColumns, 'sale', $preset),
        };
    }

    /**
     * @param  array<string, mixed>  $filters
     * @param  array<int, string>  $visibleColumns
     */
    private function documentCommission(
        ReportDefinition $definition,
        array $filters,
        array $visibleColumns,
        string $documentType,
        string $preset,
    ): ReportResult {
        $role = str_contains($preset, 'tecnico') ? 'technician' : 'salesperson';

        $columns = ReportColumnRegistry::columnsFor($definition);

        $query = CommercialDocument::query()
            ->with([
                'branch:id,name',
                'parties.partner:id,name',
                'items.product:id,commission_percent',
            ])
            ->where('type', $documentType);

        $this->applyBranchFilter($query, $filters);
        $this->applyDateRange($query, $filters, 'issue_date');

        if (($filters['status'] ?? []) !== []) {
            $query->whereIn('status', $filters['status']);
        }

        if (($filters['seller_id'] ?? []) !== []) {
            $query->whereHas('parties', fn (Builder $q) => $q
                ->where('role', $role)
                ->whereIn('partner_id', $filters['seller_id']));
        }

        $this->applyReportQuerySort($query, $definition, $filters, 'issue_date', 'desc');

        $documents = $query->limit((int) ($filters['per_page'] ?? 200))->get();

        $rows = $documents->map(function (CommercialDocument $document) use ($role) {
            $seller = $document->parties->firstWhere('role', $role)?->partner?->name;
            $customer = $document->parties->firstWhere('role', 'customer')?->partner?->name;
            $avgPercent = (float) $document->items->avg(fn ($item) => (float) ($item->product?->commission_percent ?? 0));
            $commissionValue = (float) $document->total * ($avgPercent / 100);

            return [
                'branch' => $document->branch?->name,
                'number' => $document->number,
                'seller' => $seller,
                'customer' => $customer,
                'issue_date' => $this->formatDate($document->issue_date),
                'total' => $this->formatMoney($document->total),
                'commission_percent' => number_format($avgPercent, 2, ',', '.').'%',
                'commission_value' => $this->formatMoney($commissionValue),
                'status' => $document->status,
            ];
        })->all();

        $totalCommission = array_sum(array_map(function (array $row) {
            return (float) str_replace(['.', ','], ['', '.'], preg_replace('/[^\d,.-]/', '', (string) $row['commission_value']));
        }, $rows));

        return $this->buildReportResult(
            $definition,
            $columns,
            $visibleColumns,
            $rows,
            [
                'count' => count($rows),
                'total_commission' => $this->formatMoney($totalCommission),
            ],
            $filters,
        );
    }

    /**
     * @param  array<string, mixed>  $filters
     * @param  array<int, string>  $visibleColumns
     */
    private function lineCommission(
        ReportDefinition $definition,
        array $filters,
        array $visibleColumns,
        bool $isService,
    ): ReportResult {
        $columns = ReportColumnRegistry::columnsFor($definition);

        $query = CommercialDocumentItem::query()
            ->with([
                'product:id,name,commission_percent,is_service',
                'document.branch:id,name',
                'document.parties.partner:id,name',
            ])
            ->whereHas('document', function (Builder $q) use ($filters) {
                $q->where('type', 'sale');
                $this->applyDateRange($q, $filters, 'issue_date');
            })
            ->whereHas('product', fn (Builder $q) => $q->where('is_service', $isService));

        $this->applyReportQuerySort($query, $definition, $filters, 'total', 'desc');

        $items = $query->limit((int) ($filters['per_page'] ?? 200))->get();

        $rows = $items->map(function (CommercialDocumentItem $item) {
            $document = $item->document;
            $percent = (float) ($item->product?->commission_percent ?? 0);
            $commission = (float) $item->total * ($percent / 100);

            return [
                'branch' => $document?->branch?->name,
                'document_number' => $document?->number,
                'seller' => $document?->parties->firstWhere('role', 'salesperson')?->partner?->name,
                'product' => $item->description ?: $item->product?->name,
                'total' => $this->formatMoney($item->total),
                'commission_percent' => number_format($percent, 2, ',', '.').'%',
                'commission_value' => $this->formatMoney($commission),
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
}
