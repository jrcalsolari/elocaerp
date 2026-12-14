<?php

namespace App\Http\Controllers\Settings;

use App\Enums\EntityType;
use App\Http\Controllers\Concerns\ExportsCatalogList;
use App\Http\Controllers\Controller;
use App\Http\Requests\BulkDestroyRequest;
use App\Http\Requests\Settings\StoreStatusDefinitionRequest;
use App\Http\Requests\Settings\UpdateStatusDefinitionRequest;
use App\Models\DocumentStatusInterval;
use App\Models\Role;
use App\Models\StatusDefinition;
use App\Services\Status\StatusDefinitionService;
use App\Services\Status\StatusWorkflowEditor;
use App\Services\Tql\SimpleFieldQlSchema;
use App\Services\Tql\SimpleFieldQlService;
use App\Support\Authorization\SystemRoles;
use App\Support\Export\CatalogListExportPresenter;
use App\Support\Http\AppliesEntityListFilters;
use App\Support\Http\HandlesModelDeletion;
use App\Support\Http\ListQuery;
use App\Support\Http\ResolvesListModalProps;
use App\Support\Status\StatusModuleDefinition;
use App\Support\Status\StatusModuleRegistry;
use App\Support\Tql\StatusDefinitionTqlFields;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Spatie\Activitylog\Models\Activity;
use Symfony\Component\HttpFoundation\StreamedResponse;

class StatusDefinitionController extends Controller
{
    use ExportsCatalogList;
    use HandlesModelDeletion;
    use ResolvesListModalProps;

    public function __construct(
        private readonly StatusDefinitionService $situations,
        private readonly StatusWorkflowEditor $workflowEditor,
        private readonly StatusModuleRegistry $registry,
    ) {}

    public function index(Request $request, SimpleFieldQlService $tql): Response
    {
        $fields = StatusDefinitionTqlFields::definitions();
        $modules = collect($this->registry->configurable());
        $entityTypes = $modules->map(fn (StatusModuleDefinition $module) => [
            'value' => $module->entityType()->value,
            'label' => $module->label(),
            'group' => $module->group(),
        ])->values();
        $configurableTypes = $entityTypes->pluck('value')->all();

        $query = StatusDefinition::query()->whereIn('entity_type', $configurableTypes);
        $query->search($request->input('search'));
        $filterValues = AppliesEntityListFilters::apply($query, $request, $fields, $tql, []);
        $moduleCounts = $this->moduleCounts($query);

        $entityType = in_array($request->input('entity_type'), $configurableTypes, true)
            ? (string) $request->input('entity_type')
            : null;

        if ($entityType !== null) {
            $query->where('entity_type', $entityType);
        }

        ListQuery::applySort(
            $query,
            $request,
            ['entity_type', 'key', 'label', 'base_status', 'category', 'sort_order', 'is_active', 'created_at'],
            'entity_type',
            'asc',
        );
        $query->orderBy('sort_order');

        if ($entityType !== null) {
            $request->session()->put('settings.statuses.module', $entityType);
        }

        $remembered = $request->session()->get('settings.statuses.module');
        $selectedModule = $entityType
            ?? (in_array($remembered, $configurableTypes, true) ? $remembered : $this->defaultModule($configurableTypes));

        $statuses = $query->paginate(ListQuery::resolvePerPage($request))->withQueryString();
        $usage = $this->situations->usageCounts($statuses->getCollection());
        $statuses->getCollection()->transform(fn (StatusDefinition $definition) => $this->present($definition, $usage));

        return Inertia::render('Settings/Statuses/Index', [
            'entityTypes' => $entityTypes,
            'statusModules' => fn () => $this->situations->modulesSchema(),
            'moduleCounts' => $moduleCounts,
            'needsReviewCount' => StatusDefinition::query()->whereIn('entity_type', $configurableTypes)->where('needs_review', true)->count(),
            'statuses' => $statuses,
            'filters' => ListQuery::filters($request, [
                ...$filterValues,
                'entity_type' => $entityType,
            ]),
            'tqlSchema' => SimpleFieldQlSchema::build($fields),
            'fieldLabels' => StatusDefinitionTqlFields::labels(),
            'exportConfig' => CatalogListExportPresenter::config('statuses'),
            'selectedModule' => $selectedModule,
            'moduleSummaries' => fn () => $this->moduleSummaries($modules),
            'moduleSituations' => fn () => $this->moduleSituations($selectedModule),
            'workflow' => fn () => $selectedModule !== null
                ? $this->workflowEditor->workflow((string) $request->input('workflow_entity', $selectedModule))
                : null,
            'modalProps' => $this->resolveListModalProps(
                $request,
                StatusDefinition::class,
                fn () => [
                    'record' => null,
                    'entityTypes' => $entityTypes,
                    'statusModules' => $this->situations->modulesSchema(),
                    'defaultEntityType' => $entityType,
                    'roleOptions' => $this->roleOptions(),
                ],
                fn (StatusDefinition $statusDefinition) => [
                    'record' => $this->present($statusDefinition, $this->situations->usageCounts([$statusDefinition])),
                    'entityTypes' => $entityTypes,
                    'statusModules' => $this->situations->modulesSchema(),
                    'workflow' => $this->workflowEditor->workflow($statusDefinition->entityTypeValue()),
                    'usage' => $this->usage($statusDefinition),
                    'roleOptions' => $this->roleOptions(),
                    'siblings' => StatusDefinition::query()
                        ->where('entity_type', $statusDefinition->entityTypeValue())
                        ->where('id', '!=', $statusDefinition->getKey())
                        ->orderBy('sort_order')
                        ->get(['id', 'label', 'base_status', 'key', 'color', 'icon'])
                        ->map(fn (StatusDefinition $sibling) => [
                            'id' => $sibling->getKey(),
                            'label' => $sibling->label,
                            'base' => $sibling->baseKey(),
                            'color' => $sibling->color,
                            'icon' => $sibling->icon,
                        ])
                        ->values(),
                ],
            ),
        ]);
    }

    /** Ordem das áreas na coluna de módulos. */
    private const GROUP_ORDER = ['Comercial', 'Operação', 'Financeiro', 'Campo', 'Cadastros', 'Integrações'];

    /**
     * @param  list<string>  $configurableTypes
     */
    private function defaultModule(array $configurableTypes): ?string
    {
        return in_array(EntityType::Sale->value, $configurableTypes, true) ? EntityType::Sale->value : ($configurableTypes[0] ?? null);
    }

    /**
     * Coluna de módulos: nome, área, quantas situações e quantas aguardam revisão.
     *
     * @param  Collection<int, StatusModuleDefinition>  $modules
     * @return list<array<string, mixed>>
     */
    private function moduleSummaries($modules): array
    {
        $types = $modules->map(fn (StatusModuleDefinition $module) => $module->entityType()->value)->all();
        $counts = StatusDefinition::query()->whereIn('entity_type', $types)
            ->selectRaw('entity_type, count(*) as total, sum(case when needs_review = 1 then 1 else 0 end) as review')
            ->groupBy('entity_type')
            ->get()
            ->keyBy(fn (StatusDefinition $row) => $row->entityTypeValue());

        return $modules
            ->map(fn (StatusModuleDefinition $module) => [
                'entity_type' => $module->entityType()->value,
                'label' => $module->label(),
                'group' => $module->group(),
                'count' => (int) ($counts[$module->entityType()->value]->total ?? 0),
                'needs_review' => (int) ($counts[$module->entityType()->value]->review ?? 0),
                'allows_custom' => $module->allowsCustomSituations(),
                'workflow_editable' => $module->workflowEditable(),
            ])
            ->sortBy(fn (array $item) => [array_search($item['group'], self::GROUP_ORDER, true) === false ? 99 : array_search($item['group'], self::GROUP_ORDER, true), $item['label']])
            ->values()
            ->all();
    }

    /**
     * Todas as situações do módulo escolhido (sem paginação: são poucas).
     *
     * @return list<array<string, mixed>>
     */
    private function moduleSituations(?string $entityType): array
    {
        if ($entityType === null) {
            return [];
        }

        $definitions = StatusDefinition::query()->where('entity_type', $entityType)->orderBy('sort_order')->orderBy('label')->get();
        $usage = $this->situations->usageCounts($definitions);

        return $definitions->map(fn (StatusDefinition $definition) => $this->present($definition, $usage))->values()->all();
    }

    /**
     * @return list<array{value: string, label: string}>
     */
    private function roleOptions(): array
    {
        return Role::query()
            ->whereNotIn('name', SystemRoles::hiddenFromProfileManagement())
            ->orderBy('label')
            ->orderBy('name')
            ->get()
            ->map(fn (Role $role) => ['value' => $role->name, 'label' => $role->displayLabel()])
            ->values()
            ->all();
    }

    /**
     * @param  array<string, int>  $usage
     * @return array<string, mixed>
     */
    private function present(StatusDefinition $definition, array $usage): array
    {
        $base = $definition->baseState();

        return [
            ...$definition->toArray(),
            'entity_type' => $definition->entityTypeValue(),
            'base_status' => $definition->baseKey(),
            'base_label' => $base?->label,
            'category' => $definition->resolvedCategory()?->value,
            'category_label' => $definition->resolvedCategory()?->label(),
            'module_label' => $definition->module()?->label(),
            'records_count' => $usage[(string) $definition->getKey()] ?? 0,
        ];
    }

    /**
     * Aba Uso: quantos registros, tempo médio na situação e últimas alterações da configuração.
     *
     * @return array{records: int, average_seconds: int|null, entries: int, changes: list<array<string, mixed>>}
     */
    private function usage(StatusDefinition $definition): array
    {
        $intervals = DocumentStatusInterval::query()->where('status_definition_id', $definition->getKey());

        return [
            'records' => $this->situations->usageCount($definition),
            'average_seconds' => ($average = (clone $intervals)->whereNotNull('duration_seconds')->avg('duration_seconds')) !== null ? (int) round((float) $average) : null,
            'entries' => (clone $intervals)->count(),
            'changes' => Activity::query()
                ->where('log_name', 'status_workflow')
                ->where('subject_type', $definition->getMorphClass())
                ->where('subject_id', $definition->getKey())
                ->latest()
                ->limit(8)
                ->with('causer')
                ->get()
                ->map(fn (Activity $activity) => [
                    'id' => $activity->getKey(),
                    'event' => $activity->event,
                    'description' => $activity->description,
                    'causer' => $activity->causer?->name,
                    'at' => $activity->created_at?->toIso8601String(),
                    'fields' => array_keys((array) ($activity->attribute_changes['attributes'] ?? [])),
                ])
                ->values()
                ->all(),
        ];
    }

    /**
     * @return array<string, int>
     */
    private function moduleCounts(Builder $query): array
    {
        return (clone $query)
            ->reorder()
            ->select('entity_type')
            ->selectRaw('count(*) as aggregate')
            ->groupBy('entity_type')
            ->get()
            ->mapWithKeys(function (StatusDefinition $row) {
                $type = $row->entity_type instanceof EntityType
                    ? $row->entity_type->value
                    : (string) $row->entity_type;

                return [$type => (int) $row->aggregate];
            })
            ->all();
    }

    public function export(Request $request): StreamedResponse|\Symfony\Component\HttpFoundation\Response
    {
        return $this->exportCatalogList($request, 'statuses');
    }

    public function store(StoreStatusDefinitionRequest $request): RedirectResponse
    {
        $definition = $this->situations->create($request->validated());

        return back()->with('success', "Situação \"{$definition->label}\" criada.");
    }

    public function update(UpdateStatusDefinitionRequest $request, StatusDefinition $statusDefinition): RedirectResponse
    {
        $this->situations->update($statusDefinition, $request->validated());

        return back()->with('success', 'Situação atualizada.');
    }

    public function makeInitial(StatusDefinition $statusDefinition): RedirectResponse
    {
        $this->situations->makeInitial($statusDefinition);

        return back()->with('success', "\"{$statusDefinition->label}\" agora é a situação inicial.");
    }

    public function makeBaseDefault(StatusDefinition $statusDefinition): RedirectResponse
    {
        $this->situations->makeBaseDefault($statusDefinition);

        return back()->with('success', "\"{$statusDefinition->label}\" agora é a padrão de \"{$statusDefinition->baseState()?->label}\".");
    }

    public function reorder(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'entity_type' => ['required', 'string'],
            'ids' => ['required', 'array', 'max:500'],
            'ids.*' => ['uuid'],
        ]);

        $this->situations->reorder($validated['entity_type'], $validated['ids']);

        return back();
    }

    public function updateWorkflow(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'entity_type' => ['required', 'string'],
            'transitions' => ['present', 'array', 'max:2000'],
            'transitions.*.from_id' => ['required', 'uuid'],
            'transitions.*.to_id' => ['required', 'uuid'],
            'transitions.*.label' => ['nullable', 'string', 'max:100'],
            'transitions.*.required_permission' => ['nullable', 'string', 'max:150'],
            'transitions.*.required_fields' => ['nullable', 'array'],
            'transitions.*.required_fields.*' => ['string', 'max:100'],
            'transitions.*.condition_tql' => ['nullable', 'string', 'max:1000'],
            'transitions.*.requires_comment' => ['boolean'],
            'transitions.*.requires_confirmation' => ['boolean'],
            'transitions.*.is_active' => ['boolean'],
        ]);

        $this->workflowEditor->sync($validated['entity_type'], $validated['transitions']);

        return back()->with('success', 'Fluxo de transições salvo.');
    }

    public function destroy(Request $request, StatusDefinition $statusDefinition): RedirectResponse
    {
        $migrateToId = $request->input('migrate_to');

        if (! filled($migrateToId)) {
            return $this->deleteModel($statusDefinition, 'Situação removida.');
        }

        $migrateTo = StatusDefinition::query()->find($migrateToId);

        if ($migrateTo === null) {
            throw ValidationException::withMessages(['migrate_to' => 'Situação de destino não encontrada.']);
        }

        $this->situations->delete($statusDefinition, $migrateTo);

        return back()->with('success', "Situação removida; registros movidos para \"{$migrateTo->label}\".");
    }

    public function bulkDestroy(BulkDestroyRequest $request): RedirectResponse
    {
        return $this->bulkDeleteModels($request, StatusDefinition::class, 'Situações removidas.');
    }
}
