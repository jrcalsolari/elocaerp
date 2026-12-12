<?php

namespace App\Http\Controllers\Fiscal;

use App\Http\Controllers\Concerns\ExportsCatalogList;
use App\Http\Controllers\Controller;
use App\Http\Requests\BulkDestroyRequest;
use App\Http\Requests\Fiscal\StoreTaxGroupRequest;
use App\Http\Requests\Fiscal\UpdateTaxGroupRequest;
use App\Http\Requests\Fiscal\UpdateTaxGroupRulesRequest;
use App\Models\Branch;
use App\Models\OperationNature;
use App\Models\TaxGroup;
use App\Services\Fiscal\FiscalSimulatorService;
use App\Services\Fiscal\TaxGroupRulesService;
use App\Services\Fiscal\TaxSituationCodeCache;
use App\Services\Tql\SimpleFieldQlSchema;
use App\Services\Tql\SimpleFieldQlService;
use App\Support\Export\CatalogListExportPresenter;
use App\Support\Fiscal\FiscalClassTribCatalog;
use App\Support\Http\AppliesEntityListFilters;
use App\Support\Http\FlashesRelationSaved;
use App\Support\Http\HandlesModelDeletion;
use App\Support\Http\ListQuery;
use App\Support\Http\ResolvesListModalProps;
use App\Support\Tql\TaxGroupTqlFields;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class TaxGroupController extends Controller
{
    use ExportsCatalogList;
    use FlashesRelationSaved;
    use HandlesModelDeletion;
    use ResolvesListModalProps;

    public function index(
        Request $request,
        SimpleFieldQlService $tql,
        TaxGroupRulesService $rulesService,
        TaxSituationCodeCache $taxCodes,
        FiscalSimulatorService $simulator,
    ): Response {
        $fields = TaxGroupTqlFields::definitions();
        $query = TaxGroup::query();
        $filterValues = AppliesEntityListFilters::apply($query, $request, $fields, $tql, ['name', 'description']);
        $createFormProps = $this->createPayload($rulesService, $taxCodes, $simulator);

        return Inertia::render('Fiscal/TaxGroups/Index', [
            'taxGroups' => ListQuery::paginate($query, $request, ['name', 'active', 'created_at'], 'name', 'asc'),
            'filters' => ListQuery::filters($request, $filterValues),
            'tqlSchema' => SimpleFieldQlSchema::build($fields),
            'fieldLabels' => TaxGroupTqlFields::labels(),
            'exportConfig' => CatalogListExportPresenter::config('tax-groups'),
            'createFormProps' => $createFormProps,
            'modalProps' => $this->resolveListModalProps(
                $request,
                TaxGroup::class,
                fn () => $createFormProps,
                fn (TaxGroup $group) => $this->editPayload($group, $rulesService, $taxCodes, $simulator),
            ),
        ]);
    }

    public function edit(
        TaxGroup $taxGroup,
        TaxGroupRulesService $rulesService,
        TaxSituationCodeCache $taxCodes,
        FiscalSimulatorService $simulator,
    ): Response {
        return Inertia::render(
            'Fiscal/TaxGroups/Edit',
            $this->editPayload($taxGroup, $rulesService, $taxCodes, $simulator),
        );
    }

    public function export(Request $request): StreamedResponse|\Symfony\Component\HttpFoundation\Response
    {
        return $this->exportCatalogList($request, 'tax-groups');
    }

    public function store(StoreTaxGroupRequest $request, TaxGroupRulesService $rulesService): RedirectResponse
    {
        if ($request->boolean('is_default')) {
            TaxGroup::query()->update(['is_default' => false]);
        }

        $validated = $request->validated();
        $taxGroup = TaxGroup::query()->create($this->metaAttributes($validated));
        $rulesService->sync($taxGroup, $validated);

        return $this->redirectWithRelationSaved(
            $request,
            'taxGroup',
            $taxGroup,
            redirect()->route('fiscal.tax-groups.index')->with('success', 'Grupo tributário criado.'),
            'Grupo tributário criado.',
        );
    }

    public function update(UpdateTaxGroupRequest $request, TaxGroup $taxGroup, TaxGroupRulesService $rulesService): RedirectResponse
    {
        if ($request->boolean('is_default')) {
            TaxGroup::query()->where('id', '!=', $taxGroup->id)->update(['is_default' => false]);
        }

        $validated = $request->validated();
        $taxGroup->update($this->metaAttributes($validated));
        $rulesService->sync($taxGroup, $validated);

        return $this->redirectWithRelationSaved(
            $request,
            'taxGroup',
            $taxGroup->fresh(),
            redirect()->route('fiscal.tax-groups.index')->with('success', 'Grupo tributário atualizado.'),
            'Grupo tributário atualizado.',
        );
    }

    public function updateRules(
        UpdateTaxGroupRulesRequest $request,
        TaxGroup $taxGroup,
        TaxGroupRulesService $rulesService,
    ): RedirectResponse {
        $rulesService->sync($taxGroup, $request->validated());

        return redirect()->route('fiscal.tax-groups.index')->with('success', 'Regras tributárias salvas.');
    }

    public function destroy(TaxGroup $taxGroup): RedirectResponse
    {
        return $this->deleteModel($taxGroup, 'Grupo tributário removido.');
    }

    public function bulkDestroy(BulkDestroyRequest $request): RedirectResponse
    {
        return $this->bulkDeleteModels($request, TaxGroup::class, 'Grupos tributários removidos.');
    }

    /**
     * @return array<string, mixed>
     */
    private function createPayload(
        TaxGroupRulesService $rulesService,
        TaxSituationCodeCache $taxCodes,
        FiscalSimulatorService $simulator,
    ): array {
        return [
            'record' => null,
            'taxGroup' => null,
            'rules' => $rulesService->emptyFormPayload(),
            ...$this->formLookups($taxCodes, $simulator),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function editPayload(
        TaxGroup $taxGroup,
        TaxGroupRulesService $rulesService,
        TaxSituationCodeCache $taxCodes,
        FiscalSimulatorService $simulator,
    ): array {
        return [
            'record' => $taxGroup,
            'taxGroup' => $taxGroup,
            'rules' => $rulesService->toFormPayload($taxGroup),
            ...$this->formLookups($taxCodes, $simulator),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function formLookups(TaxSituationCodeCache $taxCodes, FiscalSimulatorService $simulator): array
    {
        return [
            'taxSituationCodes' => $taxCodes->all(),
            'classTribCodes' => FiscalClassTribCatalog::forForm(),
            'branches' => Branch::query()->orderBy('name')->get(['id', 'name', 'active']),
            'operationNatures' => OperationNature::query()
                ->where('active', true)
                ->orderBy('name')
                ->get(['id', 'name', 'cfop_internal', 'cfop_interstate']),
            ...$simulator->formCatalog(),
        ];
    }

    /**
     * @param  array<string, mixed>  $validated
     * @return array<string, mixed>
     */
    private function metaAttributes(array $validated): array
    {
        return Arr::only($validated, ['name', 'description', 'is_default', 'active']);
    }
}
