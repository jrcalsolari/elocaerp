<?php

namespace App\Ai\Tools\FiscalRejection;

use App\Ai\Catalog\FiscalRejectionAgentSchema;
use App\Ai\Tools\Concerns\AuthorizesErpTool;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use Stringable;

class GetFiscalRejectionSchemaTool implements Tool
{
    use AuthorizesErpTool;

    public function __construct(
        private readonly FiscalRejectionAgentSchema $schema,
    ) {}

    public function description(): Stringable|string
    {
        return 'Playbook do analista de rejeição NF-e: RN-FAT-04, menus do ERP e tools de correção.';
    }

    public function handle(Request $request): Stringable|string
    {
        if ($error = $this->checkPermission('fiscal.documents.view')) {
            return $error;
        }

        return $this->json($this->schema->build());
    }

    public function schema(JsonSchema $schema): array
    {
        return [];
    }
}
