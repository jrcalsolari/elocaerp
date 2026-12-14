<?php

namespace App\Ai\Tools\StatusDefinitions;

use App\Ai\Support\AiAssistantContext;
use App\Ai\Tools\Concerns\AuthorizesErpTool;
use App\Ai\Tools\Concerns\ConfirmsBeforeMutating;
use App\Http\Requests\Settings\UpdateStatusDefinitionRequest;
use App\Models\StatusDefinition;
use App\Services\Status\StatusDefinitionService;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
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

        foreach (['label', 'color', 'icon', 'description', 'base_status'] as $field) {
            if ($request->has($field)) {
                $payload[$field] = trim((string) $request->string($field)) ?: null;
            }
        }

        foreach (['is_initial', 'is_active', 'blocks_editing', 'show_in_listing'] as $flag) {
            if ($request->has($flag)) {
                $payload[$flag] = $request->boolean($flag);
            }
        }

        if (is_array($request['behaviors'] ?? null)) {
            $payload['behaviors'] = array_merge((array) ($status->behaviors ?? []), $request['behaviors']);
        }

        if ($payload === []) {
            return $this->json(['error' => 'Nenhum campo para atualizar.']);
        }

        $payload['label'] ??= $status->label;

        $formRequest = UpdateStatusDefinitionRequest::create('/', 'PUT', $payload);
        $formRequest->definition = $status;
        $formRequest->prepareForValidationPublic();
        $validator = Validator::make($formRequest->all(), $formRequest->rules(), $formRequest->messages());

        if ($validator->fails()) {
            return $this->json(['error' => 'Validação falhou.', 'details' => $validator->errors()->all()]);
        }

        try {
            $status = app(StatusDefinitionService::class)->update($status, $validator->validated());
        } catch (ValidationException $exception) {
            return $this->json(['error' => 'Validação falhou.', 'details' => collect($exception->errors())->flatten()->all()]);
        }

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
            'description' => $schema->string(),
            'color' => $schema->string()->description('Hex (#rrggbb) ou token de cor'),
            'icon' => $schema->string(),
            'base_status' => $schema->string()->description('Novo estado base (só situações criadas pelo usuário e sem registros, ou pendentes de revisão)'),
            'is_initial' => $schema->boolean(),
            'is_active' => $schema->boolean(),
            'behaviors' => $schema->object()->description('Comportamentos a alterar (chave => valor), conforme o schema do módulo'),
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
