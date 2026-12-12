<?php

namespace App\Ai\Tools\PdvScales;

use App\Ai\Catalog\PdvScaleAgentSchema;
use App\Ai\Tools\Concerns\AuthorizesErpTool;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use Stringable;

class GetPdvScaleSchemaTool implements Tool
{
    use AuthorizesErpTool;

    public function __construct(
        private readonly PdvScaleAgentSchema $schema,
    ) {}

    public function description(): Stringable|string
    {
        return 'Retorna schema de balanças PDV.';
    }

    public function handle(Request $request): Stringable|string
    {
        if ($error = $this->checkPermission('settings.pdv_scales.view')) {
            return $error;
        }

        return $this->json($this->schema->build());
    }

    public function schema(JsonSchema $schema): array
    {
        return [];
    }
}
