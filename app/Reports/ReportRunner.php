<?php

namespace App\Reports;

use App\Reports\Contracts\ReportEngineInterface;
use App\Reports\Support\ReportDisplayFormatter;
use App\Reports\Support\ReportFooterTotals;
use App\Reports\Support\ReportSort;
use Illuminate\Contracts\Container\Container;

class ReportRunner
{
    /** @var array<int, ReportEngineInterface> */
    private array $engines;

    public function __construct(
        Container $container,
        private readonly ReportDisplayFormatter $displayFormatter,
    ) {
        $this->engines = array_map(
            fn (string $class) => $container->make($class),
            [
                Engines\PartnerReportEngine::class,
                Engines\ProductReportEngine::class,
                Engines\AssetReportEngine::class,
                Engines\CommercialDocumentReportEngine::class,
                Engines\CommercialLineReportEngine::class,
                Engines\SaleReservationReportEngine::class,
                Engines\FinancialReportEngine::class,
                Engines\StockReportEngine::class,
                Engines\FiscalReportEngine::class,
                Engines\ActivityReportEngine::class,
                Engines\RankingReportEngine::class,
                Engines\AbcReportEngine::class,
                Engines\CommissionReportEngine::class,
                Engines\EquipmentReportEngine::class,
                Engines\StatusTimeReportEngine::class,
                Engines\OperationalReturnReportEngine::class,
                Engines\OperationalShipmentReportEngine::class,
                Engines\InspectionReportEngine::class,
                Engines\CommitmentReportEngine::class,
                Engines\BillingCycleReportEngine::class,
                Engines\TicketStageTimeReportEngine::class,
                Engines\FieldVisitReportEngine::class,
                Engines\FieldPendingReportEngine::class,
                Engines\FieldExpenseReportEngine::class,
                Engines\FieldFormSubmissionReportEngine::class,
                Engines\FieldVisitStatusTimeReportEngine::class,
                Engines\FieldKmRodadoReportEngine::class,
                Engines\BankSlipReportEngine::class,
            ],
        );
    }

    public function run(string $reportId, array $filters): ReportResult
    {
        $definition = ReportCatalog::findOrFail($reportId);
        $visibleColumns = is_array($filters['columns'] ?? null) ? $filters['columns'] : [];

        foreach ($this->engines as $engine) {
            if ($engine->supports($definition->engine)) {
                $result = $engine->run($definition, $filters, $visibleColumns);

                return $this->withDisplayTotals(
                    $definition,
                    $this->withSortedRows($definition, $this->withLocalizedRows($definition, $result)),
                );
            }
        }

        abort(500, "Engine não registrado para: {$definition->engine}");
    }

    private function withLocalizedRows(ReportDefinition $definition, ReportResult $result): ReportResult
    {
        $rows = $this->displayFormatter->localizeRows($definition, $result->rows);

        if ($rows === $result->rows) {
            return $result;
        }

        return new ReportResult(
            reportId: $result->reportId,
            label: $result->label,
            columns: $result->columns,
            rows: $rows,
            totals: $result->totals,
            filters: $result->filters,
            meta: $result->meta,
            columnCatalog: $result->columnCatalog,
        );
    }

    private function withSortedRows(ReportDefinition $definition, ReportResult $result): ReportResult
    {
        if (! ReportSort::usesMemorySort($definition)) {
            return $result;
        }

        $sort = ReportSort::resolve($definition, $result->filters, $result->fullColumnCatalog());
        if ($sort === null) {
            return $result;
        }

        $rows = ReportSort::sortRows($result->rows, $sort['key'], $sort['direction']);

        return new ReportResult(
            reportId: $result->reportId,
            label: $result->label,
            columns: $result->columns,
            rows: $rows,
            totals: $result->totals,
            filters: $result->filters,
            meta: $result->meta,
            columnCatalog: $result->columnCatalog,
        );
    }

    private function withDisplayTotals(ReportDefinition $definition, ReportResult $result): ReportResult
    {
        $totals = ReportFooterTotals::filter($definition, $result->totals);

        if ($totals === $result->totals) {
            return $result;
        }

        return new ReportResult(
            reportId: $result->reportId,
            label: $result->label,
            columns: $result->columns,
            rows: $result->rows,
            totals: $totals,
            filters: $result->filters,
            meta: $result->meta,
            columnCatalog: $result->columnCatalog,
        );
    }
}
