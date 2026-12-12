<?php

namespace App\Ai\Tools\CustomFields;

use App\Ai\Support\AiAssistantContext;
use App\Ai\Tools\Concerns\AuthorizesErpTool;
use App\Ai\Tools\Concerns\ConfirmsBeforeMutating;
use App\Http\Requests\Settings\UpdateCustomFieldRequest;
use App\Models\CustomFieldDefinition;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Laravel\Ai\Contracts\Approvable;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use Stringable;

class UpdateCustomFieldTool implements Approvable, Tool
{
    use AuthorizesErpTool;
    use ConfirmsBeforeMutating;

    public function __construct(
        private readonly AiAssistantContext $context,
    ) {}

    public function description(): Stringable|string
    {
        return 'Atualiza campo extra. custom_field_id ou key+entity_type+scope para localizar.';
    }

    protected function mutationPermission(): string
    {
        return 'settings.custom_fields.update';
    }

    public function handle(Request $request): Stringable|string
    {
        if ($error = $this->checkPermission('settings.custom_fields.update')) {
            return $error;
        }

        $field = $this->resolveField($request);

        if (! $field instanceof CustomFieldDefinition) {
            return $field;
        }

        $payload = [];

        if ($request->has('label') && (string) $request->string('label') !== '') {
            $payload['label'] = trim((string) $request->string('label'));
        }

        if ($request->has('type') && (string) $request->string('type') !== '') {
            $payload['type'] = trim((string) $request->string('type'));
        }

        if ($request->has('group')) {
            $payload['group'] = trim((string) $request->string('group')) ?: null;
        }

        if ($request->has('sort_order')) {
            $payload['sort_order'] = (int) $request->integer('sort_order');
        }

        if ($request->has('active')) {
            $payload['active'] = $request->boolean('active');
        }

        if ($payload === []) {
            return $this->json(['error' => 'Nenhum campo para atualizar.']);
        }

        $formRequest = new UpdateCustomFieldRequest;
        $rules = collect($formRequest->rules())
            ->map(fn (array|string $rule) => is_array($rule) ? array_merge(['sometimes'], $rule) : ['sometimes', $rule])
            ->all();

        $validator = Validator::make($payload, $rules, $formRequest->messages());

        if ($validator->fails()) {
            return $this->json(['error' => 'Validação falhou.', 'details' => $validator->errors()->all()]);
        }

        $field->update($validator->validated());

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
            'custom_field_id' => $schema->string()->description('UUID do campo'),
            'entity_type' => $schema->string()->description('Módulo para localizar por key'),
            'scope' => $schema->string()->description('Escopo para localizar por key'),
            'key' => $schema->string()->description('Chave para localizar'),
            'label' => $schema->string(),
            'type' => $schema->string(),
            'group' => $schema->string(),
            'sort_order' => $schema->integer(),
            'active' => $schema->boolean(),
        ];
    }

    private function resolveField(Request $request): CustomFieldDefinition|string
    {
        $fieldId = (string) $request->string('custom_field_id');

        if ($fieldId === '' || ! Str::isUuid($fieldId)) {
            $stored = $this->context->customFieldEntity()['id'] ?? null;
            $fieldId = is_string($stored) ? $stored : '';
        }

        if ($fieldId !== '' && Str::isUuid($fieldId)) {
            $field = CustomFieldDefinition::query()->find($fieldId);

            if ($field) {
                return $field;
            }
        }

        $key = trim((string) $request->string('key'));
        $entityType = trim((string) $request->string('entity_type'));
        $scope = trim((string) $request->string('scope'));

        if ($key !== '' && $entityType !== '') {
            $query = CustomFieldDefinition::query()
                ->where('entity_type', $entityType)
                ->where('key', $key);

            if ($scope !== '') {
                $query->where('scope', $scope);
            }

            $field = $query->first();

            if ($field) {
                return $field;
            }
        }

        return $this->json(['error' => 'Campo extra não encontrado. Use QueryCustomFieldsTool.']);
    }
}
