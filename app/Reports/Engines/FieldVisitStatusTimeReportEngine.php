<?php

namespace App\Reports\Engines;

use App\Models\FieldVisitStatusEvent;
use App\Reports\Concerns\BuildsReportRows;
use App\Reports\Contracts\ReportEngineInterface;
use App\Reports\ReportDefinition;
use App\Reports\ReportResult;
use App\Reports\Support\ReportColumnRegistry;
use App\Reports\Support\ReportFilters;
use Carbon\Carbon;
use Illuminate\Support\Collection;

class FieldVisitStatusTimeReportEngine implements ReportEngineInterface
{
    use BuildsReportRows;

    public function supports(string $engine): bool
    {
        return $engine === 'field_visit_status_time';
    }

    public function run(ReportDefinition $definition, array $filters, array $visibleColumns = []): ReportResult
    {
        ReportFilters::defaultPeriod($filters);

        $columns = ReportColumnRegistry::columnsFor($definition);

        $query = FieldVisitStatusEvent::query()
            ->with([
                'visit:id,sequence,commercial_document_id',
                'visit.serviceOrder:id,number',
                'visit.serviceOrder.parties.partner:id,name',
            ]);

        $this->applyDateRange($query, $filters, 'created_at');

        if (($filters['status'] ?? []) !== []) {
            $query->whereIn('to_status', $filters['status']);
        }

        $this->applyReportQuerySort($query, $definition, $filters, 'created_at', 'asc');

        $events = $query->limit((int) ($filters['per_page'] ?? 500))->get();

        $visitIds = $events->pluck('field_visit_id')->unique()->filter()->all();
        $nextByVisit = FieldVisitStatusEvent::query()
            ->whereIn('field_visit_id', $visitIds)
            ->orderBy('created_at')
            ->get()
            ->groupBy('field_visit_id');

        $rows = $events->map(function (FieldVisitStatusEvent $event) use ($nextByVisit) {
            $visit = $event->visit;
            $order = $visit?->serviceOrder;
            $customer = $order?->parties->firstWhere('role', 'customer')?->partner?->name;

            $exitedAt = $this->resolveExitAt($event, $nextByVisit->get($event->field_visit_id));

            $seconds = 0;
            if ($event->created_at) {
                $end = $exitedAt ?? now();
                $seconds = $event->created_at->diffInSeconds(Carbon::parse($end));
            }

            return [
                'document_number' => $order?->number,
                'customer' => $customer,
                'status' => $event->to_status,
                'entered_at' => $this->formatDateTime($event->created_at),
                'exited_at' => $this->formatDateTime($exitedAt),
                'duration' => $this->formatDuration((int) $seconds),
                'visit_sequence' => $visit?->sequence,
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

    /**
     * @param  Collection<int, FieldVisitStatusEvent>|null  $eventsForVisit
     */
    private function resolveExitAt(FieldVisitStatusEvent $event, $eventsForVisit): ?Carbon
    {
        if ($eventsForVisit === null) {
            return null;
        }

        $sorted = $eventsForVisit->sortBy('created_at')->values();
        $index = $sorted->search(fn (FieldVisitStatusEvent $row) => $row->id === $event->id);
        if ($index === false) {
            return null;
        }

        $next = $sorted->get($index + 1);

        return $next?->created_at;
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
