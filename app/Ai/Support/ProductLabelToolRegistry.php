<?php

namespace App\Ai\Support;

use App\Ai\Catalog\ProductLabelAgentSchema;
use App\Ai\Tools\ProductLabels\CreateProductLabelTool;
use App\Ai\Tools\ProductLabels\DeleteProductLabelTool;
use App\Ai\Tools\ProductLabels\DuplicateProductLabelTool;
use App\Ai\Tools\ProductLabels\GetProductLabelSchemaTool;
use App\Ai\Tools\ProductLabels\GetProductLabelTool;
use App\Ai\Tools\ProductLabels\QueryProductLabelsTool;
use App\Ai\Tools\ProductLabels\UpdateProductLabelDesignTool;
use App\Ai\Tools\ProductLabels\UpdateProductLabelTool;
use App\Services\ProductLabels\ProductLabelService;
use Laravel\Ai\Contracts\Tool;

class ProductLabelToolRegistry
{
    /**
     * @return array<int, Tool>
     */
    public function instances(AiAssistantContext $context): array
    {
        $service = app(ProductLabelService::class);

        return [
            new GetProductLabelSchemaTool(app(ProductLabelAgentSchema::class)),
            new QueryProductLabelsTool,
            new GetProductLabelTool($context, $service),
            new CreateProductLabelTool($service),
            new UpdateProductLabelTool($context, $service),
            new UpdateProductLabelDesignTool($context, $service),
            new DuplicateProductLabelTool($context, $service),
            new DeleteProductLabelTool($context, $service),
        ];
    }
}
