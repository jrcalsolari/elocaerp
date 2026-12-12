<?php

namespace App\Support\Export;

use App\Reports\ReportResult;

final class TabularExportData
{
    /**
     * @param  array<int, array{key: string, label: string}>  $columns
     * @param  array<int, array<string, mixed>>  $rows
     */
    public function __construct(
        public string $title,
        public array $columns,
        public array $rows,
    ) {}

    public static function fromReportResult(ReportResult $result): self
    {
        return new self(
            title: $result->label,
            columns: $result->columns,
            rows: $result->rows,
        );
    }
}
