<?php

namespace App\Ai\Tools\FormRequiredFields;

use App\Ai\Catalog\FormRequiredFieldAgentSchema;
use App\Ai\Support\AiAssistantContext;
use App\Ai\Tools\Concerns\AuthorizesErpTool;
use App\Ai\Tools\FormRequiredFields\Concerns\ResolvesFormRequiredFieldScope;
use App\Enums\EntityType;
use App\Services\Form\FormRequiredFieldService;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use Stringable;

class GetFormRequiredFieldsTool implements Tool
{
    use AuthorizesErpTool;
    use ResolvesFormRequiredFieldScope;

    public function __construct(
        private readonly FormRequiredFieldAgentSchema $schema,
        private readonly FormRequiredFieldService $service,
        private readonly AiAssistantContext $context,
    ) {}

    public function description(): Stringable|string
    {
        return 'Retorna catálogo de campos obrigatórios para entity_type + scope.';
    }

    public function handle(Request $request): Stringable|string
    {
        if ($error = $this->checkPermission('settings.form_required_fields.view')) {
            return $error;
        }

        $entityValue = trim((string) $request->string('entity_type'));
        $scopeValue = trim((string) $request->string('scope'));

        if ($entityValue === '') {
            $entityValue = (string) ($this->context->context['entity_type'] ?? EntityType::Partner->value);
        }

        if ($scopeValue === '') {
            $scopeValue = (string) ($this->context->context['scope'] ?? 'generic');
        }

        $entity = EntityType::tryFrom($entityValue);

        if (! $entity) {
            return $this->json(['error' => 'entity_type inválido.']);
        }

        $scope = $this->resolveScope($entity, $scopeValue);

        return $this->json([
            ...$this->schema->build(),
            'entity_type' => $entity->value,
            'scope' => $scope->value,
            'fields' => $this->service->catalog($entity, $scope),
        ]);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'entity_type' => $schema->string()->description('Módulo — usa contexto da tela se omitido'),
            'scope' => $schema->string()->description('Escopo — usa contexto da tela se omitido'),
        ];
    }
}
