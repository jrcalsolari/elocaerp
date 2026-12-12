<?php

namespace App\Ai\Tools\Ncms;

use App\Ai\Catalog\NcmAgentSchema;
use App\Ai\Tools\Concerns\AuthorizesErpTool;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use Stringable;

class GetNcmSchemaTool implements Tool
{
    use AuthorizesErpTool;

    public function __construct(
        private readonly NcmAgentSchema $schema,
    ) {}

    public function description(): Stringable|string
    {
        return 'Retorna o schema oficial de NCMs e tools disponíveis. '
            .'Consulte na primeira mensagem ou antes de create/update.';
    }

    public function handle(Request $request): Stringable|string
    {
        if ($error = $this->checkPermission('fiscal.ncms.view')) {
            return $error;
        }

        return $this->json($this->schema->build());
    }

    public function schema(JsonSchema $schema): array
    {
        return [];
    }
}
