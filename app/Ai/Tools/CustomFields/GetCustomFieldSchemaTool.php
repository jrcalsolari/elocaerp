<?php

namespace App\Ai\Tools\CustomFields;

use App\Ai\Catalog\CustomFieldAgentSchema;
use App\Ai\Tools\Concerns\AuthorizesErpTool;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use Stringable;

class GetCustomFieldSchemaTool implements Tool
{
    use AuthorizesErpTool;

    public function __construct(
        private readonly CustomFieldAgentSchema $schema,
    ) {}

    public function description(): Stringable|string
    {
        return 'Retorna schema de campos extras (tipos, entity_types, campos).';
    }

    public function handle(Request $request): Stringable|string
    {
        if ($error = $this->checkPermission('settings.custom_fields.view')) {
            return $error;
        }

        return $this->json($this->schema->build());
    }

    public function schema(JsonSchema $schema): array
    {
        return [];
    }
}
