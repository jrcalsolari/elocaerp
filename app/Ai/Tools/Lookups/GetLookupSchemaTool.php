<?php

namespace App\Ai\Tools\Lookups;

use App\Ai\Catalog\LookupAgentSchema;
use App\Ai\Support\AiAssistantContext;
use App\Ai\Tools\Concerns\AuthorizesErpTool;
use App\Ai\Tools\Lookups\Concerns\ResolvesLookupDefinition;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use Stringable;

class GetLookupSchemaTool implements Tool
{
    use AuthorizesErpTool;
    use ResolvesLookupDefinition;

    public function __construct(
        private readonly AiAssistantContext $context,
        private readonly LookupAgentSchema $schema,
    ) {}

    public function description(): Stringable|string
    {
        return 'Retorna schema do cadastro auxiliar atual (campos, regras, tools).';
    }

    public function handle(Request $request): Stringable|string
    {
        $definition = $this->lookupDefinition($this->context);

        if ($error = $this->checkPermission($definition['permissions']['view'])) {
            return $error;
        }

        return $this->json($this->schema->build($definition['key']));
    }

    public function schema(JsonSchema $schema): array
    {
        return [];
    }
}
