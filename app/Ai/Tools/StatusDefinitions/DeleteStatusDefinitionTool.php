<?php

namespace App\Ai\Tools\StatusDefinitions;

use App\Ai\Support\AiAssistantContext;
use App\Ai\Tools\Concerns\AuthorizesErpTool;
use App\Enums\EntityType;
use App\Models\StatusDefinition;
use App\Services\Status\StatusDefinitionService;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Laravel\Ai\Concerns\InteractsWithApprovals;
use Laravel\Ai\Contracts\Approvable;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use Stringable;

class DeleteStatusDefinitionTool implements Approvable, Tool
{
    use AuthorizesErpTool;
    use InteractsWithApprovals;

    public function __construct(
        private readonly AiAssistantContext $context,
    ) {
        $this->requireApproval('Aguardando confirmação na interface.');
    }

    public function description(): Stringable|string
    {
        return 'Exclui situação criada pelo usuário (situações do sistema não podem ser excluídas). Se houver registros nela, informe migrate_to_id. Confirmação na UI.';
    }

    public function handle(Request $request): Stringable|string
    {
        if ($error = $this->checkPermission('settings.statuses.delete')) {
            return $error;
        }

        $statusId = (string) $request->string('status_definition_id');

        if ($statusId === '' || ! Str::isUuid($statusId)) {
            $stored = $this->context->statusDefinitionEntity()['id'] ?? null;
            $statusId = is_string($stored) ? $stored : '';
        }

        if ($statusId === '' || ! Str::isUuid($statusId)) {
            $key = trim((string) $request->string('key'));
            $entityType = trim((string) $request->string('entity_type'));

            if ($key !== '' && $entityType !== '') {
                $statusId = (string) StatusDefinition::query()
                    ->where('entity_type', EntityType::tryFrom($entityType) ?? $entityType)
                    ->where('key', $key)
                    ->value('id');
            }
        }

        $status = StatusDefinition::query()->find($statusId);

        if (! $status) {
            return $this->json(['error' => 'Situação não encontrada.']);
        }

        $label = $status->label;
        $key = $status->key;
        $migrateToId = (string) $request->string('migrate_to_id');
        $migrateTo = $migrateToId !== '' && Str::isUuid($migrateToId) ? StatusDefinition::query()->find($migrateToId) : null;

        try {
            app(StatusDefinitionService::class)->delete($status, $migrateTo);
        } catch (ValidationException $exception) {
            return $this->json(['error' => collect($exception->errors())->flatten()->implode(' ')]);
        }

        return $this->json([
            'success' => true,
            'status_definition_id' => $statusId,
            'label' => $label,
            'key' => $key,
            'ui_actions' => [['type' => 'reload_list']],
        ]);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'status_definition_id' => $schema->string()->description('UUID da situação'),
            'entity_type' => $schema->string()->description('Módulo para localizar por key'),
            'key' => $schema->string()->description('Chave alternativa'),
            'migrate_to_id' => $schema->string()->description('UUID da situação (mesmo módulo e mesmo estado base) que recebe os registros desta situação'),
        ];
    }
}
