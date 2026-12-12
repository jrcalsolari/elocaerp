<?php

namespace App\Ai\Tools\StatusDefinitions;

use App\Ai\Support\AiAssistantContext;
use App\Ai\Tools\Concerns\AuthorizesErpTool;
use App\Ai\Tools\Concerns\ConfirmsBeforeMutating;
use App\Http\Requests\Settings\UpdateStatusDefinitionRequest;
use App\Models\StatusDefinition;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Laravel\Ai\Contracts\Approvable;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use Stringable;

class UpdateStatusDefinitionTool implements Approvable, Tool
{
    use AuthorizesErpTool;
    use ConfirmsBeforeMutating;

    public function __construct(
        private readonly AiAssistantContext $context,
    ) {}

    public function description(): Stringable|string
    {
        return 'Atualiza situação existente. status_definition_id ou key+entity_type para localizar.';
    }

    protected function mutationPermission(): string
    {
        return 'settings.statuses.update';
    }

    public function handle(Request $request): Stringable|string
    {
        if ($error = $this->checkPermission('settings.statuses.update')) {
            return $error;
        }

        $status = $this->resolveStatus($request);

        if (! $status instanceof StatusDefinition) {
            return $status;
        }

        $payload = [];

        if ($request->has('label') && (string) $request->string('label') !== '') {
            $payload['label'] = trim((string) $request->string('label'));
        }

        if ($request->has('color')) {
            $payload['color'] = trim((string) $request->string('color')) ?: null;
        }

        foreach (['is_default', 'is_active', 'affects_stock', 'affects_financial', 'blocks_editing', 'show_in_listing'] as $flag) {
            if ($request->has($flag)) {
                $payload[$flag] = $request->boolean($flag);
            }
        }

        if ($request->has('sort_order')) {
            $payload['sort_order'] = (int) $request->integer('sort_order');
        }

        if ($payload === []) {
            return $this->json(['error' => 'Nenhum campo para atualizar.']);
        }

        $formRequest = new UpdateStatusDefinitionRequest;
        $rules = collect($formRequest->rules())
            ->map(fn (array|string $rule) => is_array($rule) ? array_merge(['sometimes'], $rule) : ['sometimes', $rule])
            ->all();

        $validator = Validator::make($payload, $rules, $formRequest->messages());

        if ($validator->fails()) {
            return $this->json(['error' => 'Validação falhou.', 'details' => $validator->errors()->all()]);
        }

        $validated = $validator->validated();

        if ($validated['is_default'] ?? false) {
            StatusDefinition::query()
                ->where('entity_type', $status->entity_type)
                ->where('id', '!=', $status->id)
                ->update(['is_default' => false]);
        }

        $status->update($validated);

        return $this->json([
            'success' => true,
            'status_definition_id' => $status->id,
            'label' => $status->label,
            'key' => $status->key,
            'ui_actions' => [
                ['type' => 'reload_list'],
                ['type' => 'open_record', 'status_definition_id' => $status->id],
            ],
        ]);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'status_definition_id' => $schema->string()->description('UUID da situação'),
            'entity_type' => $schema->string()->description('Módulo para localizar por key'),
            'key' => $schema->string()->description('Chave para localizar'),
            'label' => $schema->string(),
            'color' => $schema->string(),
            'is_default' => $schema->boolean(),
            'is_active' => $schema->boolean(),
            'affects_stock' => $schema->boolean(),
            'affects_financial' => $schema->boolean(),
            'blocks_editing' => $schema->boolean(),
            'show_in_listing' => $schema->boolean(),
            'sort_order' => $schema->integer(),
        ];
    }

    private function resolveStatus(Request $request): StatusDefinition|string
    {
        $statusId = (string) $request->string('status_definition_id');

        if ($statusId === '' || ! Str::isUuid($statusId)) {
            $stored = $this->context->statusDefinitionEntity()['id'] ?? null;
            $statusId = is_string($stored) ? $stored : '';
        }

        if ($statusId !== '' && Str::isUuid($statusId)) {
            $status = StatusDefinition::query()->find($statusId);

            if ($status) {
                return $status;
            }
        }

        $key = trim((string) $request->string('key'));
        $entityType = trim((string) $request->string('entity_type'));

        if ($key !== '' && $entityType !== '') {
            $status = StatusDefinition::query()
                ->where('entity_type', $entityType)
                ->where('key', $key)
                ->first();

            if ($status) {
                return $status;
            }
        }

        return $this->json(['error' => 'Situação não encontrada. Use QueryStatusDefinitionsTool.']);
    }
}
