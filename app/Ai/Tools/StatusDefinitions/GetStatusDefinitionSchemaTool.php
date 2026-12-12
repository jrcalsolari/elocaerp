<?php

namespace App\Ai\Tools\StatusDefinitions;

use App\Ai\Catalog\StatusDefinitionAgentSchema;
use App\Ai\Tools\Concerns\AuthorizesErpTool;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use Stringable;

class GetStatusDefinitionSchemaTool implements Tool
{
    use AuthorizesErpTool;

    public function __construct(
        private readonly StatusDefinitionAgentSchema $schema,
    ) {}

    public function description(): Stringable|string
    {
        return 'Retorna schema de situações (entity_types, cores, campos).';
    }

    public function handle(Request $request): Stringable|string
    {
        if ($error = $this->checkPermission('settings.statuses.view')) {
            return $error;
        }

        return $this->json($this->schema->build());
    }

    public function schema(JsonSchema $schema): array
    {
        return [];
    }
}
