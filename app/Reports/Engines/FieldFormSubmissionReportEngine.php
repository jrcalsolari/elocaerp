<?php

namespace App\Reports\Engines;

use App\Models\FieldFormSubmission;
use App\Reports\Concerns\BuildsReportRows;
use App\Reports\Contracts\ReportEngineInterface;
use App\Reports\ReportDefinition;
use App\Reports\ReportResult;
use App\Reports\Support\ReportColumnRegistry;
use App\Reports\Support\ReportFilters;
use App\Services\Tql\SimpleFieldQlService;
use App\Support\Tql\FieldFormSubmissionTqlFields;

class FieldFormSubmissionReportEngine implements ReportEngineInterface
{
    use BuildsReportRows;

    public function __construct(private readonly SimpleFieldQlService $tql) {}

    public function supports(string $engine): bool
    {
        return $engine === 'field_form_submission';
    }

    public function run(ReportDefinition $definition, array $filters, array $visibleColumns = []): ReportResult
    {
        ReportFilters::defaultPeriod($filters);

        $columns = ReportColumnRegistry::columnsFor($definition);

        $query = FieldFormSubmission::query()
            ->with([
                'template:id,name',
                'visit:id,sequence,commercial_document_id',
                'visit.serviceOrder:id,number',
            ]);

        $this->applyDateRange($query, $filters, 'created_at');

        $this->tql->applySafely($query, $filters['tql'] ?? '', FieldFormSubmissionTqlFields::definitions());

        $totalCount = (clone $query)->count();
        $this->applyReportQuerySort($query, $definition, $filters, 'created_at', 'desc');

        $submissions = $query->limit((int) ($filters['per_page'] ?? 500))->get();

        $rows = $submissions->map(fn (FieldFormSubmission $submission) => [
            'template' => $submission->template?->name,
            'visit_sequence' => $submission->visit?->sequence,
            'service_order' => $submission->visit?->serviceOrder?->number,
            'context' => $submission->context,
            'submitted_at' => $this->formatDateTime($submission->created_at),
            'answers_summary' => $this->summarizeAnswers($submission->answers ?? []),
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

    /**
     * @param  array<string, mixed>  $answers
     */
    private function summarizeAnswers(array $answers): ?string
    {
        if ($answers === []) {
            return null;
        }

        $parts = [];
        $limit = 5;
        foreach ($answers as $key => $value) {
            if (count($parts) >= $limit) {
                $parts[] = '…';
                break;
            }
            if (is_scalar($value)) {
                $parts[] = "{$key}: {$value}";
            } elseif (is_array($value)) {
                $parts[] = "{$key}: ".json_encode($value, JSON_UNESCAPED_UNICODE);
            }
        }

        $text = implode(' | ', $parts);

        return mb_strlen($text) > 200 ? mb_substr($text, 0, 197).'…' : $text;
    }
}
