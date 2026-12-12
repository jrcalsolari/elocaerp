<?php

namespace App\Http\Controllers\Fiscal;

use App\Http\Controllers\Concerns\ExportsCatalogList;
use App\Http\Controllers\Controller;
use App\Http\Requests\BulkDestroyRequest;
use App\Http\Requests\Fiscal\StoreOperationNatureRequest;
use App\Http\Requests\Fiscal\UpdateOperationNatureRequest;
use App\Models\FiscalCfop;
use App\Models\OperationNature;
use App\Models\TaxGroup;
use App\Services\Tql\SimpleFieldQlSchema;
use App\Services\Tql\SimpleFieldQlService;
use App\Support\Export\CatalogListExportPresenter;
use App\Support\Http\AppliesEntityListFilters;
use App\Support\Http\FlashesRelationSaved;
use App\Support\Http\HandlesModelDeletion;
use App\Support\Http\ListQuery;
use App\Support\Http\ResolvesListModalProps;
use App\Support\Tql\OperationNatureTqlFields;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class OperationNatureController extends Controller
{
    use ExportsCatalogList;
    use FlashesRelationSaved;
    use HandlesModelDeletion;
    use ResolvesListModalProps;

    public function index(Request $request, SimpleFieldQlService $tql): Response
    {
        $fields = OperationNatureTqlFields::definitions();
        $fields['tax_group_id']['values'] = TaxGroup::query()
            ->where('active', true)
            ->orderBy('name')
            ->get(['id', 'name'])
            ->map(fn ($group) => ['id' => (string) $group->id, 'name' => $group->name])
            ->all();

        $taxGroups = TaxGroup::query()->where('active', true)->orderBy('name')->get(['id', 'name']);
        $cfopCodes = FiscalCfop::query()->where('active', true)->orderBy('code')->get(['code', 'description']);

        $query = OperationNature::query()->with('taxGroup');
        $filterValues = AppliesEntityListFilters::apply($query, $request, $fields, $tql);
        $query->search($filterValues['search']);

        return Inertia::render('Fiscal/OperationNatures/Index', [
            'operationNatures' => ListQuery::paginate(
                $query,
                $request,
                ['name', 'pattern', 'direction', 'active', 'created_at'],
                'name',
                'asc',
            ),
            'filters' => ListQuery::filters($request, $filterValues),
            'taxGroups' => $taxGroups,
            'cfopCodes' => $cfopCodes,
            'tqlSchema' => SimpleFieldQlSchema::build($fields),
            'fieldLabels' => OperationNatureTqlFields::labels(),
            'exportConfig' => CatalogListExportPresenter::config('operation-natures'),
            'modalProps' => $this->resolveListModalProps(
                $request,
                OperationNature::class,
                fn () => ['record' => null, 'taxGroups' => $taxGroups, 'cfopCodes' => $cfopCodes],
                fn (OperationNature $operationNature) => ['record' => $operationNature, 'taxGroups' => $taxGroups, 'cfopCodes' => $cfopCodes],
            ),
        ]);
    }

    public function export(Request $request): StreamedResponse|\Symfony\Component\HttpFoundation\Response
    {
        return $this->exportCatalogList($request, 'operation-natures');
    }

    public function store(StoreOperationNatureRequest $request): RedirectResponse
    {
        $operationNature = OperationNature::query()->create($request->validated());

        return $this->backWithRelationSaved(
            $request,
            'operationNature',
            $operationNature,
            'Natureza de operação criada.',
        );
    }

    public function update(UpdateOperationNatureRequest $request, OperationNature $operationNature): RedirectResponse
    {
        $operationNature->update($request->validated());

        return $this->backWithRelationSaved(
            $request,
            'operationNature',
            $operationNature,
            'Natureza de operação atualizada.',
        );
    }

    public function destroy(OperationNature $operationNature): RedirectResponse
    {
        return $this->deleteModel($operationNature, 'Natureza de operação removida.');
    }

    public function bulkDestroy(BulkDestroyRequest $request): RedirectResponse
    {
        return $this->bulkDeleteModels($request, OperationNature::class, 'Naturezas de operação removidas.');
    }
}
