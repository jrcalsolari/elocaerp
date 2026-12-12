<?php

namespace App\Http\Controllers\Api\V1\Construtor;

use App\Construtor\Schema\ExtTableModelFactory;
use App\Http\Controllers\Controller;
use App\Http\Resources\Api\V1\ExtTableResource;
use App\Models\ConstrutorSchemaTable;
use App\Support\Api\Concerns\ResolvesApiPagination;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Validation\Rule;

class ExtTableApiController extends Controller
{
    use ResolvesApiPagination;

    public function __construct(
        private readonly ExtTableModelFactory $modelFactory,
    ) {}

    public function index(Request $request, string $table): AnonymousResourceCollection|JsonResponse
    {
        $registry = $this->resolveRegistry($table);
        $this->assertCanAccessTable($request, $registry);

        $modelClass = $this->modelFactory->make($registry);
        $query = $modelClass->newQuery();

        $this->applySearchFilter(
            $query,
            $request->string('q')->toString() ?: null,
            $registry->searchableColumns(),
        );

        return ExtTableResource::collection(
            $query->orderByDesc('created_at')
                ->paginate($this->apiPerPage($request)),
        );
    }

    public function store(Request $request, string $table): JsonResponse
    {
        $registry = $this->resolveRegistry($table);
        $this->assertCanAccessTable($request, $registry);

        $data = $this->validatePayload($request, $registry, 'create');
        $model = $this->modelFactory->make($registry);
        $record = $model->newQuery()->create($data);

        return (new ExtTableResource($record))
            ->response()
            ->setStatusCode(201);
    }

    public function show(Request $request, string $table, string $id): ExtTableResource|JsonResponse
    {
        $registry = $this->resolveRegistry($table);
        $this->assertCanAccessTable($request, $registry);

        $record = $this->findRecord($registry, $id);

        return new ExtTableResource($record);
    }

    public function update(Request $request, string $table, string $id): ExtTableResource|JsonResponse
    {
        $registry = $this->resolveRegistry($table);
        $this->assertCanAccessTable($request, $registry);

        $record = $this->findRecord($registry, $id);
        $data = $this->validatePayload($request, $registry, 'update');
        $record->update($data);

        return new ExtTableResource($record->fresh());
    }

    public function destroy(Request $request, string $table, string $id): JsonResponse
    {
        $registry = $this->resolveRegistry($table);
        $this->assertCanAccessTable($request, $registry);

        $record = $this->findRecord($registry, $id);
        $record->delete();

        return response()->json(null, 204);
    }

    private function assertCanAccessTable(Request $request, ConstrutorSchemaTable $registry): void
    {
        $user = $request->user();

        abort_unless($user?->can('construtor.use'), 403);

        $page = $registry->page;

        foreach ($page?->required_permissions ?? [] as $permission) {
            abort_unless($user->can($permission), 403);
        }
    }

    private function resolveRegistry(string $slug): ConstrutorSchemaTable
    {
        $registry = ConstrutorSchemaTable::query()->where('slug', $slug)->first();

        abort_if($registry === null, 404, 'Tabela extensão não encontrada.');

        return $registry;
    }

    private function findRecord(ConstrutorSchemaTable $registry, string $id): Model
    {
        $model = $this->modelFactory->make($registry);

        return $model->newQuery()->whereKey($id)->firstOrFail();
    }

    /**
     * @return array<string, mixed>
     */
    private function validatePayload(Request $request, ConstrutorSchemaTable $registry, string $mode): array
    {
        $rules = [];

        foreach ($registry->columns() as $column) {
            $name = (string) ($column['name'] ?? '');

            if ($name === '') {
                continue;
            }

            $ruleSet = $this->rulesForColumn($column, $mode);
            $rules[$name] = $mode === 'update'
                ? array_merge(['sometimes'], $ruleSet)
                : $ruleSet;
        }

        return $request->validate($rules);
    }

    /**
     * @param  array<string, mixed>  $column
     * @return list<mixed>
     */
    private function rulesForColumn(array $column, string $mode): array
    {
        $type = (string) ($column['type'] ?? 'string');
        $required = (bool) ($column['required'] ?? false) && $mode === 'create';
        $nullable = (bool) ($column['nullable'] ?? false) || ! $required;

        $rules = [$nullable ? 'nullable' : 'required'];

        $rules[] = match ($type) {
            'string' => 'string',
            'text' => 'string',
            'integer' => 'integer',
            'decimal' => 'numeric',
            'boolean' => 'boolean',
            'date' => 'date',
            'datetime' => 'date',
            'uuid' => 'uuid',
            'json' => 'array',
            default => 'string',
        };

        if (isset($column['fk']) && is_string($column['fk']) && preg_match('/^([a-z][a-z0-9_]*)\.id$/', $column['fk'], $matches)) {
            $rules[] = 'uuid';
            $rules[] = Rule::exists($this->resolveFkTargetTable($matches[1]), 'id');
        }

        return $rules;
    }

    private function resolveFkTargetTable(string $targetTable): string
    {
        $allowed = config('construtor.schema_store.allowed_fk_tables', []);

        if (in_array($targetTable, $allowed, true)) {
            return $targetTable;
        }

        $prefix = (string) config('construtor.schema_store.table_prefix', 'ext_');

        if (str_starts_with($targetTable, $prefix)) {
            return $targetTable;
        }

        $registry = ConstrutorSchemaTable::query()->where('slug', $targetTable)->first();

        return $registry?->table_name ?? $targetTable;
    }
}
