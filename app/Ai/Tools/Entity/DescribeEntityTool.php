<?php

namespace App\Ai\Tools\Entity;

use App\Ai\Tools\Entity\Concerns\UsesEntitySpec;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use Stringable;

class DescribeEntityTool implements Tool
{
    use UsesEntitySpec;

    public function description(): Stringable|string
    {
        return "Descreve o cadastro de {$this->spec->label}: campos que podem ser preenchidos, regras, relações, "
            .'colunas do banco com comentários e filtros TQL disponíveis. Chame antes de criar ou alterar.';
    }

    public function handle(Request $request): Stringable|string
    {
        if ($error = $this->checkPermission($this->spec->permissions['view'])) {
            return $error;
        }

        $model = new ($this->spec->model);
        $table = $model->getTable();
        $columns = Cache::remember(
            'ai:entity-columns:'.(tenancy()->initialized ? tenant('id') : 'central').':'.$table,
            now()->addMinutes(30),
            fn () => collect(Schema::connection($model->getConnectionName())->getColumns($table))
                ->mapWithKeys(fn (array $column) => [$column['name'] => trim(($column['type_name'] ?? '').' '.($column['comment'] ?? ''))])
                ->all(),
        );

        return $this->json([
            'entity' => $this->spec->entityLabel,
            'description' => $this->spec->description,
            'fields' => $this->spec->fields,
            'rules' => $this->spec->rules,
            'relations' => collect($this->spec->relations)->map(fn (array $relation) => $relation['label'])->all(),
            'can' => [
                'create' => $this->spec->canCreate() && $this->user()->can((string) $this->spec->permissions['create']),
                'update' => $this->spec->canUpdate() && $this->user()->can((string) $this->spec->permissions['update']),
                'delete' => $this->spec->canDelete() && $this->user()->can((string) $this->spec->permissions['delete']),
            ],
            'tql_fields' => array_keys(($this->spec->tqlFields)()),
            'columns' => $columns,
        ]);
    }

    public function schema(JsonSchema $schema): array
    {
        return [];
    }
}
