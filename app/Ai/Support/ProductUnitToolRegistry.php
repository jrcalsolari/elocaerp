<?php

namespace App\Ai\Support;

use App\Ai\Catalog\ProductUnitAgentSchema;
use App\Ai\Tools\ProductUnits\CreateProductUnitTool;
use App\Ai\Tools\ProductUnits\DeleteProductUnitTool;
use App\Ai\Tools\ProductUnits\GetProductUnitSchemaTool;
use App\Ai\Tools\ProductUnits\QueryProductUnitsTool;
use App\Ai\Tools\ProductUnits\UpdateProductUnitTool;
use Laravel\Ai\Contracts\Tool;

class ProductUnitToolRegistry
{
    /**
     * @return array<int, Tool>
     */
    public function instances(AiAssistantContext $context): array
    {
        return [
            new GetProductUnitSchemaTool(app(ProductUnitAgentSchema::class)),
            new QueryProductUnitsTool,
            new CreateProductUnitTool,
            new UpdateProductUnitTool($context),
            new DeleteProductUnitTool($context),
        ];
    }
}
