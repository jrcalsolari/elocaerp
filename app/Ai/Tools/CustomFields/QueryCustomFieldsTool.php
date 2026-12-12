<?php

namespace App\Ai\Tools\CustomFields;

use App\Ai\Tools\Concerns\AuthorizesErpTool;
use App\Enums\EntityType;
use App\Models\CustomFieldDefinition;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use Stringable;

class QueryCustomFieldsTool implements Tool
{
    use AuthorizesErpTool;

    public function description(): Stringable|string
    {
        return 'Lista campos extras cadastrados.';
    }

    public function handle(Request $request): Stringable|string
    {
        if ($error = $this->checkPermission('settings.custom_fields.view')) {
            return $error;
        }

        $search = trim((string) $request->string('search'));
        $entityType = trim((string) $request->string('entity_type'));

        $query = CustomFieldDefinition::query()->orderBy('entity_type')->orderBy('sort_order');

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
                    ->orWhere('label', 'like', "%{$search}%")
                    ->orWhere('group', 'like', "%{$search}%");
            });
        }

        $fields = $query->limit(25)->get([
            'id', 'entity_type', 'scope', 'key', 'label', 'type', 'group', 'active', 'sort_order',
        ]);

        return $this->json([
            'total' => $fields->count(),
            'custom_fields' => $fields->map(fn (CustomFieldDefinition $field) => [
                'id' => $field->id,
                'entity_type' => $field->entity_type instanceof EntityType ? $field->entity_type->value : (string) $field->entity_type,
                'scope' => $field->scope?->value,
                'key' => $field->key,
                'label' => $field->label,
                'type' => $field->type,
                'group' => $field->group,
                'active' => (bool) $field->active,
                'sort_order' => $field->sort_order,
            ])->all(),
        ]);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'search' => $schema->string()->description('Filtrar por chave, rótulo ou grupo'),
            'entity_type' => $schema->string()->description('Filtrar por módulo'),
        ];
    }
}
