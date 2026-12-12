<?php

namespace App\Reports;

use App\Reports\Support\ReportDisplayMeta;

class ReportResult
{
    /**
     * @param  array<int, array{key: string, label: string, sortable?: bool, default?: bool}>  $columns
     * @param  array<int, array{key: string, label: string, sortable?: bool, default?: bool}>|null  $columnCatalog
     * @param  array<int, array<string, mixed>>  $rows
     * @param  array<string, mixed>  $totals
     * @param  array<string, mixed>  $filters
     * @param  array<string, mixed>  $meta
     */
    public function __construct(
        public string $reportId,
        public string $label,
        public array $columns,
        public array $rows,
        public array $totals = [],
        public array $filters = [],
        public array $meta = [],
        public ?array $columnCatalog = null,
    ) {}

    /**
     * @return array<int, array{key: string, label: string, sortable?: bool, default?: bool}>
     */
    public function fullColumnCatalog(): array
    {
        return $this->columnCatalog ?? $this->columns;
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        $displayedRows = count($this->rows);
        $meta = ReportDisplayMeta::fromResult($displayedRows, $this->filters, $this->meta, $this->totals);

        return [
            'reportId' => $this->reportId,
            'label' => $this->label,
            'allColumns' => array_values($this->fullColumnCatalog()),
            'columns' => array_values($this->columns),
            'rows' => $this->rows,
            'totals' => $this->totals,
            'filters' => $this->filters,
            'meta' => $meta,
        ];
    }
}
