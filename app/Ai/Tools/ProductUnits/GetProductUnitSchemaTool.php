<?php

namespace App\Ai\Tools\ProductUnits;

use App\Ai\Catalog\ProductUnitAgentSchema;
use App\Ai\Tools\Concerns\AuthorizesErpTool;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use Stringable;

class GetProductUnitSchemaTool implements Tool
{
    use AuthorizesErpTool;

    public function __construct(
        private readonly ProductUnitAgentSchema $schema,
    ) {}

    public function description(): Stringable|string
    {
        return 'Retorna schema de unidades de produto (code, name, active).';
    }

    public function handle(Request $request): Stringable|string
    {
        if ($error = $this->checkPermission('settings.product_units.view')) {
            return $error;
        }

        return $this->json($this->schema->build());
    }

    public function schema(JsonSchema $schema): array
    {
        return [];
    }
}
