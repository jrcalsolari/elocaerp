<?php

namespace App\Ai\Tools\StatusDefinitions;

use App\Ai\Support\AiAssistantContext;
use App\Ai\Tools\Concerns\AuthorizesErpTool;
use App\Enums\EntityType;
use App\Models\StatusDefinition;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Str;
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
        return 'Exclui situação. Confirmação na UI.';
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
        $status->delete();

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
        ];
    }
}
