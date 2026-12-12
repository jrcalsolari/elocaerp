<?php

namespace App\Http\Controllers\Fiscal;

use App\Http\Controllers\Concerns\ExportsCatalogList;
use App\Http\Controllers\Controller;
use App\Http\Requests\BulkDestroyRequest;
use App\Http\Requests\Fiscal\StoreNcmRequest;
use App\Http\Requests\Fiscal\UpdateNcmRequest;
use App\Jobs\Fiscal\SyncNcmsJob;
use App\Models\Ncm;
use App\Services\Integrations\BrasilApiNcmService;
use App\Services\Tql\SimpleFieldQlSchema;
use App\Services\Tql\SimpleFieldQlService;
use App\Support\Export\CatalogListExportPresenter;
use App\Support\Http\AppliesEntityListFilters;
use App\Support\Http\FlashesRelationSaved;
use App\Support\Http\HandlesModelDeletion;
use App\Support\Http\ListQuery;
use App\Support\Http\ResolvesListModalProps;
use App\Support\Tql\NcmTqlFields;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Queue\Events\UniqueJobSkipped;
use Illuminate\Support\Facades\Event;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class NcmController extends Controller
{
    use ExportsCatalogList;
    use FlashesRelationSaved;
    use HandlesModelDeletion;
    use ResolvesListModalProps;

    public function index(Request $request, SimpleFieldQlService $tql): Response
    {
        $fields = NcmTqlFields::definitions();

        $query = Ncm::query();
        $filterValues = AppliesEntityListFilters::apply($query, $request, $fields, $tql);
        $query->search($filterValues['search']);

        return Inertia::render('Fiscal/Ncms/Index', [
            'ncms' => ListQuery::paginate(
                $query,
                $request,
                ['code', 'description', 'start_date', 'end_date', 'synced_at', 'created_at'],
                'code',
                'asc',
            ),
            'filters' => ListQuery::filters($request, $filterValues),
            'tqlSchema' => SimpleFieldQlSchema::build($fields),
            'fieldLabels' => NcmTqlFields::labels(),
            'exportConfig' => CatalogListExportPresenter::config('ncms'),
            'modalProps' => $this->resolveListModalProps(
                $request,
                Ncm::class,
                fn () => ['record' => null],
                fn (Ncm $ncm) => ['record' => $ncm],
            ),
        ]);
    }

    public function export(Request $request): StreamedResponse|\Symfony\Component\HttpFoundation\Response
    {
        return $this->exportCatalogList($request, 'ncms');
    }

    public function store(StoreNcmRequest $request, BrasilApiNcmService $brasilApi): RedirectResponse
    {
        $data = $request->validated();

        $trashed = Ncm::withTrashed()->where('code', $data['code'])->first();

        if ($trashed !== null && $trashed->trashed()) {
            $trashed->restore();
            $trashed->update($data);

            return $this->backWithRelationSaved($request, 'ncm', $trashed->fresh(), 'NCM restaurado e atualizado.');
        }

        if ($data['description'] === '') {
            $remote = $brasilApi->lookup($data['code']);
            if ($remote !== null) {
                $data = array_merge($data, $remote);
            }
        }

        $record = Ncm::query()->create($data);

        return $this->backWithRelationSaved($request, 'ncm', $record, 'NCM cadastrado.');
    }

    public function update(UpdateNcmRequest $request, Ncm $ncm): RedirectResponse
    {
        $ncm->update($request->validated());

        return $this->backWithRelationSaved($request, 'ncm', $ncm->fresh(), 'NCM atualizado.');
    }

    public function destroy(Ncm $ncm): RedirectResponse
    {
        return $this->deleteModel($ncm, 'NCM removido.');
    }

    public function bulkDestroy(BulkDestroyRequest $request): RedirectResponse
    {
        return $this->bulkDeleteModels($request, Ncm::class, 'NCMs removidos.');
    }

    public function sync(): RedirectResponse
    {
        $skipped = false;

        Event::listen(UniqueJobSkipped::class, function (UniqueJobSkipped $event) use (&$skipped): void {
            $skipped = $event->job instanceof SyncNcmsJob;
        });

        SyncNcmsJob::dispatch((string) tenant('id'));

        if ($skipped) {
            return back()->with('error', 'Já existe uma sincronização de NCMs em andamento.');
        }

        return back()->with('success', 'Sincronização de NCMs iniciada. A lista atualiza quando terminar.');
    }
}
