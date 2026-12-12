<?php

namespace App\Reports\Engines;

use App\Models\DocumentStatusInterval;
use App\Reports\Concerns\BuildsReportRows;
use App\Reports\Contracts\ReportEngineInterface;
use App\Reports\ReportDefinition;
use App\Reports\ReportResult;
use App\Reports\Support\ReportColumnRegistry;
use App\Reports\Support\ReportFilters;
use Illuminate\Database\Eloquent\Builder;

class StatusTimeReportEngine implements ReportEngineInterface
{
    use BuildsReportRows;

    public function supports(string $engine): bool
    {
        return $engine === 'status_time';
    }

    public function run(ReportDefinition $definition, array $filters, array $visibleColumns = []): ReportResult
    {
        ReportFilters::defaultPeriod($filters);

        $documentTypes = $definition->option('document_types', ['service_order']);

        $columns = ReportColumnRegistry::columnsFor($definition);

        $query = DocumentStatusInterval::query()
            ->with([
                'commercialDocument.parties.partner:id,name',
            ])
            ->whereHas('commercialDocument', function (Builder $q) use ($documentTypes, $filters) {
                $q->whereIn('type', $documentTypes);
                $this->applyDateRange($q, $filters, 'issue_date');
            });

        if (($filters['status'] ?? []) !== []) {
            $query->whereIn('status', $filters['status']);
        }

        $this->applyReportQuerySort($query, $definition, $filters, 'entered_at', 'asc');

        $intervals = $query->limit((int) ($filters['per_page'] ?? 200))->get();

        $rows = $intervals->map(function (DocumentStatusInterval $interval) {
            $document = $interval->commercialDocument;
            $customer = $document?->parties->firstWhere('role', 'customer')?->partner?->name;
            $seconds = $interval->duration_seconds;

            if ($seconds === null && $interval->entered_at) {
                $end = $interval->exited_at ?? now();
                $seconds = $interval->entered_at->diffInSeconds($end);
            }

            return [
                'document_number' => $document?->number,
                'customer' => $customer,
                'status' => is_object($interval->status) ? $interval->status->value : (string) $interval->status,
                'entered_at' => $this->formatDateTime($interval->entered_at),
                'exited_at' => $this->formatDateTime($interval->exited_at),
                'duration' => $this->formatDuration((int) $seconds),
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

    private function formatDuration(int $seconds): string
    {
        if ($seconds <= 0) {
            return '0m';
        }

        $days = intdiv($seconds, 86400);
        $hours = intdiv($seconds % 86400, 3600);
        $minutes = intdiv($seconds % 3600, 60);

        $parts = [];
        if ($days > 0) {
            $parts[] = "{$days}d";
        }
        if ($hours > 0) {
            $parts[] = "{$hours}h";
        }
        if ($minutes > 0 || $parts === []) {
            $parts[] = "{$minutes}m";
        }

        return implode(' ', $parts);
    }
}
