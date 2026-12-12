<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Concerns\ExportsCatalogList;
use App\Http\Controllers\Controller;
use App\Http\Requests\BulkDestroyRequest;
use App\Http\Requests\Settings\StorePdvScaleChannelRequest;
use App\Http\Requests\Settings\StorePdvScaleRequest;
use App\Http\Requests\Settings\UpdatePdvScaleRequest;
use App\Models\Branch;
use App\Models\PdvScale;
use App\Models\PdvScaleChannel;
use App\Services\Tql\SimpleFieldQlService;
use App\Support\Export\CatalogListExportPresenter;
use App\Support\Http\FlashesRelationSaved;
use App\Support\Http\HandlesModelDeletion;
use App\Support\Http\ListQuery;
use App\Support\Http\ResolvesListModalProps;
use App\Support\Http\TqlListProps;
use App\Support\Organization\LocationAccess;
use App\Support\Tql\PdvScaleTqlFields;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class PdvScaleController extends Controller
{
    use ExportsCatalogList;
    use FlashesRelationSaved;
    use HandlesModelDeletion;
    use ResolvesListModalProps;

    public function index(Request $request, SimpleFieldQlService $tql): Response
    {
        $fields = PdvScaleTqlFields::definitions();
        $fields['protocol']['values'] = [
            ['id' => 'stub', 'name' => 'Stub (v1)'],
        ];

        $query = PdvScale::query()->withCount('channels');

        $tqlProps = TqlListProps::build(
            $query,
            $request,
            $tql,
            $fields,
            PdvScaleTqlFields::labels(),
            ['name', 'model'],
        );

        $branches = Branch::query()->where('active', true)->orderBy('name')->get(['id', 'name']);

        return Inertia::render('Settings/PdvScales/Index', [
            'scales' => ListQuery::paginate($query, $request, ['name', 'model', 'protocol', 'active', 'created_at'], 'name', 'asc'),
            'filters' => ListQuery::filters($request, $tqlProps['filterValues']),
            'tqlSchema' => $tqlProps['tqlSchema'],
            'fieldLabels' => $tqlProps['fieldLabels'],
            'exportConfig' => CatalogListExportPresenter::config('pdv-scales'),
            'branches' => $branches,
            'modalProps' => $this->resolveListModalProps(
                $request,
                PdvScale::class,
                fn () => ['record' => null, 'branches' => $branches],
                fn (PdvScale $scale) => [
                    'record' => $scale->load(['channels.branch']),
                    'branches' => $branches,
                ],
            ),
        ]);
    }

    public function export(Request $request): StreamedResponse|\Symfony\Component\HttpFoundation\Response
    {
        return $this->exportCatalogList($request, 'pdv-scales');
    }

    public function store(StorePdvScaleRequest $request): RedirectResponse
    {
        $validated = $request->validated();
        $validated['protocol'] = $validated['protocol'] ?? 'stub';

        $record = PdvScale::query()->create($validated);

        return $this->backWithRelationSaved($request, 'pdvScale', $record, 'Balança cadastrada.');
    }

    public function update(UpdatePdvScaleRequest $request, PdvScale $pdvScale): RedirectResponse
    {
        $validated = $request->validated();
        $validated['protocol'] = $validated['protocol'] ?? 'stub';

        $pdvScale->update($validated);

        return $this->backWithRelationSaved($request, 'pdvScale', $pdvScale->fresh(), 'Balança atualizada.');
    }

    public function destroy(PdvScale $pdvScale): RedirectResponse
    {
        return $this->deleteModel($pdvScale, 'Balança removida.');
    }

    public function bulkDestroy(BulkDestroyRequest $request): RedirectResponse
    {
        return $this->bulkDeleteModels($request, PdvScale::class, 'Balanças removidas.');
    }

    public function storeChannel(StorePdvScaleChannelRequest $request, PdvScale $pdvScale): RedirectResponse
    {
        $validated = $request->validated();
        LocationAccess::resolveForAuthenticatedUser()->assertCanAccessBranch($validated['branch_id'] ?? null);

        $pdvScale->channels()->create($validated);

        return back()->with('success', 'Canal de balança cadastrado.');
    }

    public function destroyChannel(PdvScaleChannel $channel): RedirectResponse
    {
        LocationAccess::resolveForAuthenticatedUser()->assertCanAccessBranch($channel->branch_id);

        $channel->delete();

        return back()->with('success', 'Canal removido.');
    }
}
