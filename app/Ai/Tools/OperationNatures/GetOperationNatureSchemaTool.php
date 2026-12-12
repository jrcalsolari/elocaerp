<?php

namespace App\Ai\Tools\OperationNatures;

use App\Ai\Catalog\OperationNatureAgentSchema;
use App\Ai\Tools\Concerns\AuthorizesErpTool;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use Stringable;

class GetOperationNatureSchemaTool implements Tool
{
    use AuthorizesErpTool;

    public function __construct(
        private readonly OperationNatureAgentSchema $schema,
    ) {}

    public function description(): Stringable|string
    {
        return 'Retorna o schema oficial de naturezas de operação e tools disponíveis. '
            .'Consulte na primeira mensagem ou antes de create/update.';
    }

    public function handle(Request $request): Stringable|string
    {
        if ($error = $this->checkPermission('fiscal.operation_natures.view')) {
            return $error;
        }

        return $this->json($this->schema->build());
    }

    public function schema(JsonSchema $schema): array
    {
        return [];
    }
}
