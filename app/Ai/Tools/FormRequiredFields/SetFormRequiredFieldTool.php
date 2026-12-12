<?php

namespace App\Ai\Tools\FormRequiredFields;

use App\Ai\Support\AiAssistantContext;
use App\Ai\Tools\Concerns\AuthorizesErpTool;
use App\Ai\Tools\FormRequiredFields\Concerns\ResolvesFormRequiredFieldScope;
use App\Enums\EntityType;
use App\Services\Form\FormRequiredFieldService;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Concerns\InteractsWithApprovals;
use Laravel\Ai\Contracts\Approvable;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use Stringable;

class SetFormRequiredFieldTool implements Approvable, Tool
{
    use AuthorizesErpTool;
    use InteractsWithApprovals;
    use ResolvesFormRequiredFieldScope;

    public function __construct(
        private readonly FormRequiredFieldService $service,
        private readonly AiAssistantContext $context,
    ) {
        $this->requireApproval('Aguardando confirmação na interface.');
    }

    public function description(): Stringable|string
    {
        return 'Define um campo como obrigatório ou opcional (um por vez). Recusa campos com lock !== none.';
    }

    public function handle(Request $request): Stringable|string
    {
        if ($error = $this->checkPermission('settings.form_required_fields.update')) {
            return $error;
        }

        $entityValue = trim((string) $request->string('entity_type'));
        $scopeValue = trim((string) $request->string('scope'));
        $fieldKey = trim((string) $request->string('field_key'));

        if ($entityValue === '') {
            $entityValue = (string) ($this->context->context['entity_type'] ?? '');
        }

        if ($scopeValue === '') {
            $scopeValue = (string) ($this->context->context['scope'] ?? '');
        }

        if ($fieldKey === '') {
            return $this->json(['error' => 'Informe field_key.']);
        }

        $entity = EntityType::tryFrom($entityValue);

        if (! $entity) {
            return $this->json(['error' => 'entity_type inválido.']);
        }

        $scope = $this->resolveScope($entity, $scopeValue);
        $catalog = collect($this->service->catalog($entity, $scope));
        $field = $catalog->firstWhere('key', $fieldKey);

        if (! is_array($field)) {
            return $this->json(['error' => "Campo {$fieldKey} não encontrado no catálogo."]);
        }

        if (($field['lock'] ?? 'none') !== 'none') {
            return $this->json([
                'error' => "Campo {$fieldKey} não é configurável (lock={$field['lock']}).",
                'lock_hint' => $field['lockHint'] ?? null,
            ]);
        }

        $required = $request->has('required') ? $request->boolean('required') : true;
        $currentKeys = $this->service->extraKeys($entity, $scope);

        if ($required) {
            $nextKeys = array_values(array_unique([...$currentKeys, $fieldKey]));
        } else {
            $nextKeys = array_values(array_filter($currentKeys, fn (string $key) => $key !== $fieldKey));
        }

        $this->service->sync($entity, $scope, $nextKeys);

        return $this->json([
            'success' => true,
            'entity_type' => $entity->value,
            'scope' => $scope->value,
            'field_key' => $fieldKey,
            'field_label' => $field['label'] ?? $fieldKey,
            'required' => $required,
            'ui_actions' => [['type' => 'reload_page']],
        ]);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'entity_type' => $schema->string()->description('Módulo — usa contexto da tela se omitido'),
            'scope' => $schema->string()->description('Escopo — usa contexto da tela se omitido'),
            'field_key' => $schema->string()->description('Chave do campo no catálogo')->required(),
            'required' => $schema->boolean()->description('true=obrigatório, false=opcional'),
        ];
    }
}
