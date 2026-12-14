<?php

namespace App\Http\Controllers\Operation;

use App\Http\Controllers\Concerns\ExportsCatalogList;
use App\Http\Controllers\Controller;
use App\Models\OperationalCommitment;
use App\Services\Operation\LogisticsDashboard;
use App\Services\Operation\OperationalCommitmentService;
use App\Services\Tql\SimpleFieldQlService;
use App\Support\Export\CatalogListExportPresenter;
use App\Support\Http\KanbanListBuilder;
use App\Support\Http\ListQuery;
use App\Support\Http\ResolvesListModalProps;
use App\Support\Http\TqlListProps;
use App\Support\Tql\OperationalCommitmentTqlFields;
use App\Support\Tql\TqlRelationValues;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class OperationalCommitmentController extends Controller
{
    use ExportsCatalogList, ResolvesListModalProps;

    public function index(Request $request, SimpleFieldQlService $tql, OperationalCommitmentService $service, LogisticsDashboard $dashboard): Response
    {
        $fields = TqlRelationValues::enrichCommitmentFields(OperationalCommitmentTqlFields::definitions());
        $fields['status']['values'] = $service->statusOptions();
        $fields['commitment_type']['values'] = $service->commitmentTypeOptions();
        $fields['availability_type']['values'] = $service->availabilityTypeOptions();

        $query = $service->listQuery();

        $tqlProps = TqlListProps::build(
            $query,
            $request,
            $tql,
            $fields,
            OperationalCommitmentTqlFields::labels(),
        );

        $service->applySearch($query, trim((string) $request->input('search', '')));
        $summary = $service->summarize(clone $query);
        $service->applyCardFilter($query, $request->input('summary_card'));

        $split = KanbanListBuilder::split(
            $request,
            $query,
            $service->kanbanStatuses(),
            ['status', 'commitment_type', 'start_date', 'end_date', 'quantity', 'created_at'],
            'start_date',
            'desc',
            transformItem: fn (OperationalCommitment $commitment) => $service->withDerivedFlags($commitment),
        );

        return Inertia::render('Operation/Commitments/Index', [
            'items' => $split['items'],
            'kanban' => $split['kanban'],
            'filters' => ListQuery::filters($request, array_merge($tqlProps['filterValues'], [
                'summary_card' => $request->input('summary_card'),
            ])),
            'summary' => $summary,
            'dashboard' => $dashboard->commitments(),
            'tqlSchema' => $tqlProps['tqlSchema'],
            'fieldLabels' => $tqlProps['fieldLabels'],
            'exportConfig' => CatalogListExportPresenter::config('operation-commitments'),
            'modalProps' => $this->resolveListModalProps(
                $request,
                OperationalCommitment::class,
                fn () => ['record' => null],
                fn (OperationalCommitment $commitment) => [
                    'record' => $service->loadForShow($commitment),
                ],
            ),
        ]);
    }

    public function export(Request $request): StreamedResponse|\Symfony\Component\HttpFoundation\Response
    {
        return $this->exportCatalogList($request, 'operation-commitments');
    }
}
