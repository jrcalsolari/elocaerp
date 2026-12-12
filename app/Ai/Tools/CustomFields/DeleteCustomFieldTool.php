<?php

namespace App\Ai\Tools\CustomFields;

use App\Ai\Support\AiAssistantContext;
use App\Ai\Tools\Concerns\AuthorizesErpTool;
use App\Models\CustomFieldDefinition;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Str;
use Laravel\Ai\Concerns\InteractsWithApprovals;
use Laravel\Ai\Contracts\Approvable;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use Stringable;

class DeleteCustomFieldTool implements Approvable, Tool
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
        return 'Exclui campo extra. Confirmação na UI.';
    }

    public function handle(Request $request): Stringable|string
    {
        if ($error = $this->checkPermission('settings.custom_fields.delete')) {
            return $error;
        }

        $fieldId = (string) $request->string('custom_field_id');

        if ($fieldId === '' || ! Str::isUuid($fieldId)) {
            $stored = $this->context->customFieldEntity()['id'] ?? null;
            $fieldId = is_string($stored) ? $stored : '';
        }

        if ($fieldId === '' || ! Str::isUuid($fieldId)) {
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

                $fieldId = (string) $query->value('id');
            }
        }

        $field = CustomFieldDefinition::query()->find($fieldId);

        if (! $field) {
            return $this->json(['error' => 'Campo extra não encontrado.']);
        }

        $label = $field->label;
        $key = $field->key;
        $field->delete();

        return $this->json([
            'success' => true,
            'custom_field_id' => $fieldId,
            'label' => $label,
            'key' => $key,
            'ui_actions' => [['type' => 'reload_list']],
        ]);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'custom_field_id' => $schema->string()->description('UUID do campo'),
            'entity_type' => $schema->string()->description('Módulo para localizar por key'),
            'scope' => $schema->string()->description('Escopo para localizar por key'),
            'key' => $schema->string()->description('Chave alternativa'),
        ];
    }
}
