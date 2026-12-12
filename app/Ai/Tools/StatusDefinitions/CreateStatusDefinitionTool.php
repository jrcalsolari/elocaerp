<?php

namespace App\Ai\Tools\StatusDefinitions;

use App\Ai\Tools\Concerns\AuthorizesErpTool;
use App\Ai\Tools\Concerns\ConfirmsBeforeMutating;
use App\Http\Requests\Settings\StoreStatusDefinitionRequest;
use App\Models\StatusDefinition;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Facades\Validator;
use Laravel\Ai\Contracts\Approvable;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use Stringable;

class CreateStatusDefinitionTool implements Approvable, Tool
{
    use AuthorizesErpTool;
    use ConfirmsBeforeMutating;

    private const COLORS = ['gray', 'green', 'red', 'amber', 'blue', 'indigo', 'purple'];

    public function description(): Stringable|string
    {
        return 'Cria situação (pede confirmação na interface). Chave única por módulo.';
    }

    protected function mutationPermission(): string
    {
        return 'settings.statuses.create';
    }

    public function handle(Request $request): Stringable|string
    {
        if ($error = $this->checkPermission('settings.statuses.create')) {
            return $error;
        }

        $payload = [
            'entity_type' => trim((string) $request->string('entity_type')),
            'key' => trim((string) $request->string('key')),
            'label' => trim((string) $request->string('label')),
            'color' => trim((string) $request->string('color')) ?: null,
            'is_default' => $request->has('is_default') ? $request->boolean('is_default') : false,
            'is_active' => $request->has('is_active') ? $request->boolean('is_active') : true,
            'affects_stock' => $request->has('affects_stock') ? $request->boolean('affects_stock') : false,
            'affects_financial' => $request->has('affects_financial') ? $request->boolean('affects_financial') : false,
            'blocks_editing' => $request->has('blocks_editing') ? $request->boolean('blocks_editing') : false,
            'show_in_listing' => $request->has('show_in_listing') ? $request->boolean('show_in_listing') : true,
            'sort_order' => $request->has('sort_order') ? (int) $request->integer('sort_order') : 0,
        ];

        $formRequest = new StoreStatusDefinitionRequest;
        $validator = Validator::make($payload, $formRequest->rules(), $formRequest->messages());

        if ($validator->fails()) {
            return $this->json(['error' => 'Validação falhou.', 'details' => $validator->errors()->all()]);
        }

        $validated = $validator->validated();

        if ($validated['is_default'] ?? false) {
            StatusDefinition::query()
                ->where('entity_type', $validated['entity_type'])
                ->update(['is_default' => false]);
        }

        $status = StatusDefinition::query()->create($validated);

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
            'entity_type' => $schema->string()->description('Módulo (EntityType)')->required(),
            'key' => $schema->string()->description('Chave única no módulo')->required(),
            'label' => $schema->string()->description('Rótulo')->required(),
            'color' => $schema->string()->description('Cor: '.implode(', ', self::COLORS)),
            'is_default' => $schema->boolean(),
            'is_active' => $schema->boolean(),
            'affects_stock' => $schema->boolean(),
            'affects_financial' => $schema->boolean(),
            'blocks_editing' => $schema->boolean(),
            'show_in_listing' => $schema->boolean(),
            'sort_order' => $schema->integer(),
        ];
    }
}
