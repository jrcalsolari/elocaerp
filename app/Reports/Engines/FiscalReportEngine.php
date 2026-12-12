<?php

namespace App\Reports\Engines;

use App\Enums\FiscalDocumentType;
use App\Models\FiscalDocument;
use App\Reports\Concerns\BuildsReportRows;
use App\Reports\Contracts\ReportEngineInterface;
use App\Reports\ReportDefinition;
use App\Reports\ReportResult;
use App\Reports\Support\ReportColumnRegistry;
use App\Reports\Support\ReportFilters;

class FiscalReportEngine implements ReportEngineInterface
{
    use BuildsReportRows;

    public function supports(string $engine): bool
    {
        return $engine === 'fiscal';
    }

    public function run(ReportDefinition $definition, array $filters, array $visibleColumns = []): ReportResult
    {
        ReportFilters::defaultPeriod($filters);

        $fiscalType = (string) $definition->option('fiscal_type', 'nfe');

        $columns = ReportColumnRegistry::columnsFor($definition);

        $query = FiscalDocument::query()
            ->with(['partner:id,name', 'branch:id,name'])
            ->where('type', $fiscalType);

        $this->applyBranchFilter($query, $filters);
        $this->applyDateRange($query, $filters, 'issue_date');

        if (($filters['status'] ?? []) !== []) {
            $query->whereIn('status', $filters['status']);
        }

        $this->applyReportQuerySort($query, $definition, $filters, 'issue_date', 'desc');

        $documents = $query->limit((int) ($filters['per_page'] ?? 200))->get();

        $rows = $documents->map(fn (FiscalDocument $doc) => [
            'number' => $doc->number,
            'access_key' => $doc->access_key,
            'partner' => $doc->partner?->name,
            'issue_date' => $this->formatDate($doc->issue_date),
            'status' => $doc->status,
            'subtotal' => $this->formatMoney($doc->subtotal),
            'tax_total' => $this->formatMoney($doc->tax_total),
            'total' => $this->formatMoney($doc->total),
            'branch' => $doc->branch?->name,
            'type' => $doc->type instanceof FiscalDocumentType ? $doc->type->label() : $doc->type,
        ])->all();

        return $this->buildReportResult(
            $definition,
            $columns,
            $visibleColumns,
            $rows,
            [
                'count' => count($rows),
                'total_value' => $this->formatMoney($documents->sum('total')),
            ],
            $filters,
        );
    }
}
