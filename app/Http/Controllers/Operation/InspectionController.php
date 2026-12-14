<?php

namespace App\Http\Controllers\Operation;

use App\Enums\EntityType;
use App\Enums\FormRequiredScope;
use App\Http\Controllers\Concerns\ExportsCatalogList;
use App\Http\Controllers\Concerns\InteractsWithFormRequiredFields;
use App\Http\Controllers\Controller;
use App\Http\Requests\BulkDestroyRequest;
use App\Http\Requests\Operation\StoreInspectionRequest;
use App\Http\Requests\Operation\UpdateInspectionRequest;
use App\Models\Asset;
use App\Models\CommercialDocument;
use App\Models\Inspection;
use App\Models\ReturnEntry;
use App\Services\Operation\InspectionService;
use App\Services\Operation\LogisticsDashboard;
use App\Services\Tql\SimpleFieldQlService;
use App\Support\Export\CatalogListExportPresenter;
use App\Support\Http\FlashesRelationSaved;
use App\Support\Http\HandlesModelDeletion;
use App\Support\Http\KanbanListBuilder;
use App\Support\Http\ListQuery;
use App\Support\Http\ResolvesListModalProps;
use App\Support\Http\TqlListProps;
use App\Support\Http\WorkspaceModalRedirect;
use App\Support\Tql\InspectionTqlFields;
use App\Support\Tql\TqlRelationValues;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class InspectionController extends Controller
{
    use ExportsCatalogList, FlashesRelationSaved;
    use HandlesModelDeletion;
    use InteractsWithFormRequiredFields;
    use ResolvesListModalProps;

    public function index(Request $request, SimpleFieldQlService $tql, LogisticsDashboard $dashboard): Response
    {
        $fields = TqlRelationValues::enrichInspectionFields(InspectionTqlFields::definitions());
        $fields['status']['values'] = [
            ['id' => 'pending', 'name' => 'Pendente'],
            ['id' => 'in_progress', 'name' => 'Em andamento'],
            ['id' => 'approved', 'name' => 'Aprovada'],
            ['id' => 'rejected', 'name' => 'Reprovada'],
        ];

        $query = Inspection::query()->with($this->inspectionRelations());

        $tqlProps = TqlListProps::build(
            $query,
            $request,
            $tql,
            $fields,
            InspectionTqlFields::labels(),
            ['notes'],
        );

        $formLookups = $this->formLookups();

        $split = KanbanListBuilder::split(
            $request,
            $query,
            KanbanListBuilder::statusesFor(EntityType::Inspection),
            ['status', 'return_id', 'asset_id', 'inspector_id', 'inspected_at', 'created_at'],
        );

        return Inertia::render('Operation/Inspections/Index', [
            'items' => $split['items'],
            'kanban' => $split['kanban'],
            'filters' => ListQuery::filters($request, $tqlProps['filterValues']),
            'tqlSchema' => $tqlProps['tqlSchema'],
            'fieldLabels' => $tqlProps['fieldLabels'],
            'dashboard' => $dashboard->inspections(),
            ...$formLookups,
            'createFormProps' => $formLookups,
            'exportConfig' => CatalogListExportPresenter::config('operation-inspections'),
            'modalProps' => $this->resolveListModalProps(
                $request,
                Inspection::class,
                fn () => ['record' => null, ...$formLookups],
                fn (Inspection $inspection) => array_merge($formLookups, [
                    'record' => $this->loadInspection($inspection),
                    'returns' => $this->returnsIncluding($formLookups['returns'], $inspection->predecessor_id),
                ]),
            ),
        ]);
    }

    public function create(Request $request): Response|RedirectResponse
    {
        if ($redirect = WorkspaceModalRedirect::forCreate($request, 'operation.inspections.create')) {
            return $redirect;
        }

        return Inertia::render('Operation/Inspections/Create', $this->formLookups());
    }

    public function store(StoreInspectionRequest $request, InspectionService $service): RedirectResponse
    {
        $inspection = $service->create(array_merge($request->validated(), [
            'status' => $request->input('status', 'pending'),
            'inspector_id' => $request->user()?->id,
        ]));

        return $this->redirectWithRelationSaved(
            $request,
            'inspection',
            $inspection,
            redirect()->route('operation.inspections.index')->with('success', 'Vistoria registrada.'),
            'Vistoria registrada.',
        );
    }

    public function update(UpdateInspectionRequest $request, Inspection $inspection, InspectionService $service): RedirectResponse
    {
        $validated = $request->validated();

        if (isset($validated['status']) && in_array($validated['status'], ['approved', 'rejected'], true)) {
            $service->complete($inspection, $validated['status'], $validated['notes'] ?? null);

            return $this->backWithRelationSaved($request, 'inspection', $inspection->fresh(), 'Vistoria concluída.');
        }

        $inspection->update($validated);

        return $this->backWithRelationSaved($request, 'inspection', $inspection->fresh(), 'Vistoria atualizada.');
    }

    public function destroy(Inspection $inspection): RedirectResponse
    {
        return $this->deleteModel($inspection, 'Vistoria removida.');
    }

    public function bulkDestroy(BulkDestroyRequest $request): RedirectResponse
    {
        return $this->bulkDeleteModels($request, Inspection::class, 'Vistorias removidas.');
    }

    /**
     * @return array<string, mixed>
     */
    protected function formLookups(): array
    {
        return array_merge([
            // QA2-COM-029: opção legível ("LOC-12 · 13/12/2026"), não "Retorno #uuid".
            'returns' => $this->returnOptions(ReturnEntry::query()->latest()->limit(50)->get()),
            'assets' => Asset::query()->with('product:id,name')->orderBy('asset_tag')->get(['id', 'asset_tag', 'serial_number', 'product_id']),
        ], $this->formRequiredFieldProps(EntityType::Inspection, FormRequiredScope::Inspection));
    }

    protected function loadInspection(Inspection $inspection): Inspection
    {
        // QA2-COM-029: o form lê `return_id` (accessor de `predecessor_id`), que precisa ir no JSON do registro.
        return $inspection->load($this->inspectionRelations())->append('return_id');
    }

    /**
     * O retorno vinculado aparece no seletor mesmo fora dos 50 mais recentes.
     *
     * @param  list<array<string, mixed>>  $options
     * @return list<array<string, mixed>>
     */
    protected function returnsIncluding(array $options, ?string $returnId): array
    {
        if (! filled($returnId) || collect($options)->contains('id', $returnId)) {
            return $options;
        }

        $entry = ReturnEntry::query()->find($returnId);

        return $entry === null ? $options : array_merge($this->returnOptions([$entry]), $options);
    }

    /**
     * @param  iterable<int, ReturnEntry>  $returns
     * @return list<array{id: string, label: string, status: mixed, occurred_at: mixed}>
     */
    protected function returnOptions(iterable $returns): array
    {
        $returns = collect($returns);
        $origins = CommercialDocument::query()
            ->whereIn('id', $returns->pluck('origin_document_id')->filter()->unique()->values())
            ->pluck('number', 'id');

        return $returns->map(function (ReturnEntry $entry) use ($origins) {
            $date = $entry->occurred_at ?? $entry->created_at;
            $label = collect([
                $origins[$entry->origin_document_id] ?? $entry->number ?? 'Retorno',
                $date?->format('d/m/Y'),
            ])->filter()->implode(' · ');

            return [
                'id' => (string) $entry->id,
                'label' => $label,
                'status' => $entry->status,
                'occurred_at' => $entry->occurred_at,
            ];
        })->values()->all();
    }

    /**
     * @return list<string>
     */
    protected function inspectionRelations(): array
    {
        return [
            'returnEntry:id,status,occurred_at,origin_document_id',
            'returnEntry.items:id,commercial_document_id,product_id,asset_id',
            'returnEntry.items.product:id,name',
            'returnEntry.items.asset:id,asset_tag,serial_number,product_id',
            'asset:id,asset_tag,serial_number,product_id',
            'asset.product:id,name',
            'inspector:id,name',
        ];
    }

    public function export(Request $request): StreamedResponse|\Symfony\Component\HttpFoundation\Response
    {
        return $this->exportCatalogList($request, 'operation-inspections');
    }
}
