<?php

namespace App\Reports\Contracts;

use App\Reports\ReportDefinition;
use App\Reports\ReportResult;

interface ReportEngineInterface
{
    public function supports(string $engine): bool;

    public function run(ReportDefinition $definition, array $filters, array $visibleColumns = []): ReportResult;
}
