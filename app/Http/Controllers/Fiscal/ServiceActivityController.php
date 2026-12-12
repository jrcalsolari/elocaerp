<?php

namespace App\Http\Controllers\Fiscal;

use App\Http\Controllers\Concerns\ExportsCatalogList;
use App\Http\Controllers\Controller;
use App\Http\Requests\BulkDestroyRequest;
use App\Http\Requests\Fiscal\StoreServiceActivityRequest;
use App\Http\Requests\Fiscal\UpdateServiceActivityRequest;
use App\Models\FiscalNbs;
use App\Models\ServiceActivity;
use App\Services\Tql\SimpleFieldQlSchema;
use App\Services\Tql\SimpleFieldQlService;
use App\Support\Export\CatalogListExportPresenter;
use App\Support\Http\AppliesEntityListFilters;
use App\Support\Http\FlashesRelationSaved;
use App\Support\Http\HandlesModelDeletion;
use App\Support\Http\ListQuery;
use App\Support\Http\ResolvesListModalProps;
use App\Support\Tql\ServiceActivityTqlFields;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ServiceActivityController extends Controller
{
    use ExportsCatalogList;
    use FlashesRelationSaved;
    use HandlesModelDeletion;
    use ResolvesListModalProps;

    public function index(Request $request, SimpleFieldQlService $tql): Response
    {
        $fields = ServiceActivityTqlFields::definitions();
        $query = ServiceActivity::query();
        $filterValues = AppliesEntityListFilters::apply($query, $request, $fields, $tql, ['service_code', 'description']);

        return Inertia::render('Fiscal/ServiceActivities/Index', [
            'serviceActivities' => ListQuery::paginate(
                $query,
                $request,
                ['service_code', 'description', 'active', 'created_at'],
                'description',
                'asc',
            ),
            'filters' => ListQuery::filters($request, $filterValues),
            'tqlSchema' => SimpleFieldQlSchema::build($fields),
            'fieldLabels' => ServiceActivityTqlFields::labels(),
            'exportConfig' => CatalogListExportPresenter::config('service-activities'),
            'modalProps' => $this->resolveListModalProps(
                $request,
                ServiceActivity::class,
                fn () => ['record' => null, 'nbsCodes' => FiscalNbs::query()->orderBy('code')->get(['code', 'description'])],
                fn (ServiceActivity $serviceActivity) => [
                    'record' => $serviceActivity,
                    'nbsCodes' => FiscalNbs::query()->orderBy('code')->get(['code', 'description']),
                ],
            ),
        ]);
    }

    public function export(Request $request): StreamedResponse|\Symfony\Component\HttpFoundation\Response
    {
        return $this->exportCatalogList($request, 'service-activities');
    }

    public function store(StoreServiceActivityRequest $request): RedirectResponse
    {
        $record = ServiceActivity::query()->create($request->validated());

        return $this->backWithRelationSaved($request, 'serviceActivity', $record, 'Atividade de serviço criada.');
    }

    public function update(UpdateServiceActivityRequest $request, ServiceActivity $serviceActivity): RedirectResponse
    {
        $serviceActivity->update($request->validated());

        return $this->backWithRelationSaved($request, 'serviceActivity', $serviceActivity->fresh(), 'Atividade de serviço atualizada.');
    }

    public function destroy(ServiceActivity $serviceActivity): RedirectResponse
    {
        return $this->deleteModel($serviceActivity, 'Atividade de serviço removida.');
    }

    public function bulkDestroy(BulkDestroyRequest $request): RedirectResponse
    {
        return $this->bulkDeleteModels($request, ServiceActivity::class, 'Atividades de serviço removidas.');
    }
}
