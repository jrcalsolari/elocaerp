<?php

namespace App\Ai\Tools\CostCenters;

use App\Ai\Catalog\CostCenterAgentSchema;
use App\Ai\Tools\Concerns\AuthorizesErpTool;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use Stringable;

class GetCostCenterSchemaTool implements Tool
{
    use AuthorizesErpTool;

    public function __construct(
        private readonly CostCenterAgentSchema $schema,
    ) {}

    public function description(): Stringable|string
    {
        return 'Retorna schema de centros de custo (code, name, active).';
    }

    public function handle(Request $request): Stringable|string
    {
        if ($error = $this->checkPermission('settings.cost_centers.view')) {
            return $error;
        }

        return $this->json($this->schema->build());
    }

    public function schema(JsonSchema $schema): array
    {
        return [];
    }
}
