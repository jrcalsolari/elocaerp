<?php

namespace App\Ai\Tools\StatusDefinitions;

use App\Ai\Tools\Concerns\AuthorizesErpTool;
use App\Enums\EntityType;
use App\Models\StatusDefinition;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use Stringable;

class QueryStatusDefinitionsTool implements Tool
{
    use AuthorizesErpTool;

    public function description(): Stringable|string
    {
        return 'Lista situações cadastradas. Filtre por módulo ou busca.';
    }

    public function handle(Request $request): Stringable|string
    {
        if ($error = $this->checkPermission('settings.statuses.view')) {
            return $error;
        }

        $search = trim((string) $request->string('search'));
        $entityType = trim((string) $request->string('entity_type'));

        $query = StatusDefinition::query()->orderBy('entity_type')->orderBy('sort_order');

        if ($entityType !== '') {
            $type = EntityType::tryFrom($entityType);

            if (! $type) {
                return $this->json(['error' => 'entity_type inválido.']);
            }

            $query->where('entity_type', $type);
        }

        if ($search !== '') {
            $query->where(function ($builder) use ($search) {
                $builder->where('key', 'like', "%{$search}%")
                    ->orWhere('label', 'like', "%{$search}%");
            });
        }

        $statuses = $query->limit(25)->get([
            'id', 'entity_type', 'key', 'label', 'color', 'is_default', 'is_active', 'sort_order',
        ]);

        return $this->json([
            'total' => $statuses->count(),
            'statuses' => $statuses->map(fn (StatusDefinition $status) => [
                'id' => $status->id,
                'entity_type' => $status->entity_type instanceof EntityType ? $status->entity_type->value : (string) $status->entity_type,
                'key' => $status->key,
                'label' => $status->label,
                'color' => $status->color,
                'is_default' => (bool) $status->is_default,
                'is_active' => (bool) $status->is_active,
                'sort_order' => $status->sort_order,
            ])->all(),
        ]);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'search' => $schema->string()->description('Filtrar por chave ou rótulo'),
            'entity_type' => $schema->string()->description('Filtrar por módulo (EntityType)'),
        ];
    }
}
