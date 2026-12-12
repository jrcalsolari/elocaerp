<?php

namespace App\Http\Controllers\Fiscal;

use App\Http\Controllers\Concerns\ExportsCatalogList;
use App\Http\Controllers\Controller;
use App\Http\Requests\BulkDestroyRequest;
use App\Http\Requests\Fiscal\StoreContractTemplateRequest;
use App\Http\Requests\Fiscal\UpdateContractTemplateRequest;
use App\Models\ContractTemplate;
use App\Services\Tql\SimpleFieldQlSchema;
use App\Services\Tql\SimpleFieldQlService;
use App\Support\Export\CatalogListExportPresenter;
use App\Support\Http\AppliesEntityListFilters;
use App\Support\Http\HandlesModelDeletion;
use App\Support\Http\ListQuery;
use App\Support\Http\ResolvesListModalProps;
use App\Support\Tql\ContractTemplateTqlFields;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ContractTemplateController extends Controller
{
    use ExportsCatalogList;
    use HandlesModelDeletion;
    use ResolvesListModalProps;

    public function index(Request $request, SimpleFieldQlService $tql): Response
    {
        $fields = ContractTemplateTqlFields::definitions();
        $query = ContractTemplate::query();
        $filterValues = AppliesEntityListFilters::apply($query, $request, $fields, $tql, ['name']);

        return Inertia::render('Fiscal/ContractTemplates/Index', [
            'items' => ListQuery::paginate(
                $query,
                $request,
                ['name', 'type', 'active', 'created_at'],
                'name',
                'asc',
            ),
            'filters' => ListQuery::filters($request, $filterValues),
            'tqlSchema' => SimpleFieldQlSchema::build($fields),
            'fieldLabels' => ContractTemplateTqlFields::labels(),
            'exportConfig' => CatalogListExportPresenter::config('contract-templates'),
            'modalProps' => $this->resolveListModalProps(
                $request,
                ContractTemplate::class,
                fn () => ['record' => null],
                fn (ContractTemplate $contractTemplate) => ['record' => $contractTemplate],
            ),
        ]);
    }

    public function export(Request $request): StreamedResponse|\Symfony\Component\HttpFoundation\Response
    {
        return $this->exportCatalogList($request, 'contract-templates');
    }

    public function store(StoreContractTemplateRequest $request): RedirectResponse
    {
        ContractTemplate::query()->create($request->validated());

        return back()->with('success', 'Modelo de contrato criado.');
    }

    public function update(UpdateContractTemplateRequest $request, ContractTemplate $contractTemplate): RedirectResponse
    {
        $contractTemplate->update($request->validated());

        return back()->with('success', 'Modelo de contrato atualizado.');
    }

    public function destroy(ContractTemplate $contractTemplate): RedirectResponse
    {
        return $this->deleteModel($contractTemplate, 'Modelo de contrato removido.');
    }

    public function bulkDestroy(BulkDestroyRequest $request): RedirectResponse
    {
        return $this->bulkDeleteModels($request, ContractTemplate::class, 'Modelos de contrato removidos.');
    }
}
