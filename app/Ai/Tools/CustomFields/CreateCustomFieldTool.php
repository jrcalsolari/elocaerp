<?php

namespace App\Ai\Tools\CustomFields;

use App\Ai\Tools\Concerns\AuthorizesErpTool;
use App\Ai\Tools\Concerns\ConfirmsBeforeMutating;
use App\Http\Requests\Settings\StoreCustomFieldRequest;
use App\Models\CustomFieldDefinition;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Facades\Validator;
use Laravel\Ai\Contracts\Approvable;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use Stringable;

class CreateCustomFieldTool implements Approvable, Tool
{
    use AuthorizesErpTool;
    use ConfirmsBeforeMutating;

    private const TYPES = ['text', 'number', 'currency', 'date', 'boolean', 'select', 'textarea'];

    public function description(): Stringable|string
    {
        return 'Cria campo extra (pede confirmação na interface).';
    }

    protected function mutationPermission(): string
    {
        return 'settings.custom_fields.create';
    }

    public function handle(Request $request): Stringable|string
    {
        if ($error = $this->checkPermission('settings.custom_fields.create')) {
            return $error;
        }

        $payload = [
            'entity_type' => trim((string) $request->string('entity_type')),
            'scope' => trim((string) $request->string('scope')) ?: null,
            'key' => trim((string) $request->string('key')),
            'label' => trim((string) $request->string('label')),
            'type' => trim((string) $request->string('type')),
            'group' => trim((string) $request->string('group')) ?: null,
            'sort_order' => $request->has('sort_order') ? (int) $request->integer('sort_order') : null,
            'active' => $request->has('active') ? $request->boolean('active') : true,
        ];

        $base = request()->duplicate();
        $base->merge($payload);
        $formRequest = StoreCustomFieldRequest::createFrom($base);
        $validator = Validator::make($payload, $formRequest->rules(), $formRequest->messages());
        $formRequest->withValidator($validator);

        if ($validator->fails()) {
            return $this->json(['error' => 'Validação falhou.', 'details' => $validator->errors()->all()]);
        }

        $field = CustomFieldDefinition::query()->create($validator->validated());

        return $this->json([
            'success' => true,
            'custom_field_id' => $field->id,
            'label' => $field->label,
            'key' => $field->key,
            'ui_actions' => [
                ['type' => 'reload_list'],
                ['type' => 'open_record', 'custom_field_id' => $field->id],
            ],
        ]);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'entity_type' => $schema->string()->description('Módulo (EntityType)')->required(),
            'scope' => $schema->string()->description('Escopo (obrigatório para partner/financial_title)'),
            'key' => $schema->string()->description('Chave única')->required(),
            'label' => $schema->string()->description('Rótulo')->required(),
            'type' => $schema->string()->description('Tipo: '.implode(', ', self::TYPES))->required(),
            'group' => $schema->string()->description('Grupo/aba'),
            'sort_order' => $schema->integer(),
            'active' => $schema->boolean(),
        ];
    }
}
