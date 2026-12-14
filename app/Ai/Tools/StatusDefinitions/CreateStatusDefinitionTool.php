<?php

namespace App\Ai\Tools\StatusDefinitions;

use App\Ai\Tools\Concerns\AuthorizesErpTool;
use App\Ai\Tools\Concerns\ConfirmsBeforeMutating;
use App\Http\Requests\Settings\StoreStatusDefinitionRequest;
use App\Services\Status\StatusDefinitionService;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Laravel\Ai\Contracts\Approvable;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use Stringable;

class CreateStatusDefinitionTool implements Approvable, Tool
{
    use AuthorizesErpTool;
    use ConfirmsBeforeMutating;

    private const COLORS = ['gray', 'green', 'red', 'amber', 'blue', 'indigo', 'purple', 'emerald'];

    public function description(): Stringable|string
    {
        return 'Cria situação ligada a um estado base do módulo, com comportamentos do módulo (pede confirmação na interface).';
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

        $payload = array_filter([
            'entity_type' => trim((string) $request->string('entity_type')),
            'base_status' => trim((string) $request->string('base_status')),
            'key' => trim((string) $request->string('key')) ?: null,
            'label' => trim((string) $request->string('label')),
            'description' => trim((string) $request->string('description')) ?: null,
            'color' => trim((string) $request->string('color')) ?: null,
            'icon' => trim((string) $request->string('icon')) ?: null,
            'is_initial' => $request->has('is_initial') ? $request->boolean('is_initial') : null,
            'is_active' => $request->has('is_active') ? $request->boolean('is_active') : true,
            'behaviors' => is_array($request['behaviors'] ?? null) ? $request['behaviors'] : null,
            'blocks_editing' => $request->has('blocks_editing') ? $request->boolean('blocks_editing') : null,
            'show_in_listing' => $request->has('show_in_listing') ? $request->boolean('show_in_listing') : null,
        ], fn ($value) => $value !== null);

        $formRequest = StoreStatusDefinitionRequest::create('/', 'POST', $payload);
        $formRequest->prepareForValidationPublic();
        $validator = Validator::make($formRequest->all(), $formRequest->rules(), $formRequest->messages());

        if ($validator->fails()) {
            return $this->json(['error' => 'Validação falhou.', 'details' => $validator->errors()->all()]);
        }

        try {
            $status = app(StatusDefinitionService::class)->create($validator->validated());
        } catch (ValidationException $exception) {
            return $this->json(['error' => 'Validação falhou.', 'details' => collect($exception->errors())->flatten()->all()]);
        }

        return $this->json([
            'success' => true,
            'status_definition_id' => $status->id,
            'label' => $status->label,
            'key' => $status->key,
            'base_status' => $status->base_status,
            'ui_actions' => [
                ['type' => 'reload_list'],
                ['type' => 'open_record', 'status_definition_id' => $status->id],
            ],
        ]);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'entity_type' => $schema->string()->description('Módulo (EntityType). Use GetStatusDefinitionSchemaTool para ver módulos, estados base e comportamentos.')->required(),
            'base_status' => $schema->string()->description('Estado base (o que a situação representa no sistema), uma das bases do módulo.')->required(),
            'label' => $schema->string()->description('Nome exibido')->required(),
            'key' => $schema->string()->description('Chave (opcional; gerada a partir do nome)'),
            'description' => $schema->string()->description('Texto de ajuda'),
            'color' => $schema->string()->description('Cor em hex (#rrggbb) ou token: '.implode(', ', self::COLORS)),
            'icon' => $schema->string()->description('Nome do ícone (kebab-case)'),
            'is_initial' => $schema->boolean()->description('Situação inicial do módulo'),
            'is_active' => $schema->boolean(),
            'behaviors' => $schema->object()->description('Comportamentos configuráveis do módulo (chave => valor), conforme o schema do módulo'),
        ];
    }
}
