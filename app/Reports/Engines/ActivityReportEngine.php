<?php

namespace App\Reports\Engines;

use App\Reports\Concerns\BuildsReportRows;
use App\Reports\Contracts\ReportEngineInterface;
use App\Reports\ReportDefinition;
use App\Reports\ReportResult;
use App\Reports\Support\ReportColumnRegistry;
use App\Reports\Support\ReportFilters;
use Spatie\Activitylog\Models\Activity;

class ActivityReportEngine implements ReportEngineInterface
{
    use BuildsReportRows;

    public function supports(string $engine): bool
    {
        return $engine === 'activity';
    }

    public function run(ReportDefinition $definition, array $filters, array $visibleColumns = []): ReportResult
    {
        ReportFilters::defaultPeriod($filters);

        $columns = ReportColumnRegistry::columnsFor($definition);

        $query = Activity::query()->with('causer:id,name');

        if (filled($filters['date_from'] ?? null)) {
            $query->whereDate('created_at', '>=', $filters['date_from']);
        }

        if (filled($filters['date_to'] ?? null)) {
            $query->whereDate('created_at', '<=', $filters['date_to']);
        }

        if (filled($filters['description'] ?? null)) {
            $query->where('description', 'like', '%'.$filters['description'].'%');
        }

        $totalCount = (clone $query)->count();

        $this->applyReportQuerySort($query, $definition, $filters, 'created_at', 'desc');

        $activities = $query->limit((int) ($filters['per_page'] ?? 200))->get();

        $rows = $activities->map(fn (Activity $activity) => [
            'occurred_at' => $this->formatDateTime($activity->created_at),
            'user' => $activity->causer?->name ?? 'Sistema',
            'event' => $activity->event,
            'subject' => class_basename((string) $activity->subject_type).' #'.$activity->subject_id,
            'description' => $activity->description,
        ])->all();

        return $this->buildReportResult(
            $definition,
            $columns,
            $visibleColumns,
            $rows,
            ['count' => $totalCount],
            $filters,
            ['totalRows' => $totalCount],
        );
    }
}
