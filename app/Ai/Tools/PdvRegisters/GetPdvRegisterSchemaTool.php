<?php

namespace App\Ai\Tools\PdvRegisters;

use App\Ai\Catalog\PdvRegisterAgentSchema;
use App\Ai\Tools\Concerns\AuthorizesErpTool;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use Stringable;

class GetPdvRegisterSchemaTool implements Tool
{
    use AuthorizesErpTool;

    public function __construct(
        private readonly PdvRegisterAgentSchema $schema,
    ) {}

    public function description(): Stringable|string
    {
        return 'Retorna schema de caixas PDV.';
    }

    public function handle(Request $request): Stringable|string
    {
        if ($error = $this->checkPermission('settings.pdv_registers.view')) {
            return $error;
        }

        return $this->json($this->schema->build());
    }

    public function schema(JsonSchema $schema): array
    {
        return [];
    }
}
