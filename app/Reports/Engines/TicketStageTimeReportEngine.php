<?php

namespace App\Reports\Engines;

use App\Models\TicketStageInterval;
use App\Reports\Concerns\BuildsReportRows;
use App\Reports\Contracts\ReportEngineInterface;
use App\Reports\ReportDefinition;
use App\Reports\ReportResult;
use App\Reports\Support\ReportColumnRegistry;
use App\Reports\Support\ReportFilters;
use Illuminate\Database\Eloquent\Builder;

class TicketStageTimeReportEngine implements ReportEngineInterface
{
    use BuildsReportRows;

    public function supports(string $engine): bool
    {
        return $engine === 'ticket_stage_time';
    }

    public function run(ReportDefinition $definition, array $filters, array $visibleColumns = []): ReportResult
    {
        ReportFilters::defaultPeriod($filters);

        $columns = ReportColumnRegistry::columnsFor($definition);

        $query = TicketStageInterval::query()
            ->with([
                'commercialDocument:id,number',
                'commercialDocument.parties.partner:id,name',
            ])
            ->whereHas('commercialDocument', function (Builder $q) use ($filters) {
                $this->applyDateRange($q, $filters, 'issue_date');
            });

        if (($filters['status'] ?? []) !== []) {
            $query->whereIn('status', $filters['status']);
        }

        $this->applyReportQuerySort($query, $definition, $filters, 'entered_at', 'desc');

        $intervals = $query->limit((int) ($filters['per_page'] ?? 200))->get();

        $rows = $intervals->map(function (TicketStageInterval $interval) {
            $document = $interval->commercialDocument;
            $customer = $document?->parties->firstWhere('role', 'customer')?->partner?->name;
            $duration = $interval->duration_seconds;
            $durationLabel = $duration !== null
                ? gmdate($duration >= 86400 ? 'd\\d H\\h i\\m' : 'H\\h i\\m', $duration)
                : null;

            return [
                'document_number' => $document?->number,
                'customer' => $customer,
                'status' => $interval->status instanceof \BackedEnum ? $interval->status->value : $interval->status,
                'entered_at' => $this->formatDateTime($interval->entered_at),
                'exited_at' => $this->formatDateTime($interval->exited_at),
                'duration' => $durationLabel,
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
