<?php

namespace App\Ai\Support;

use App\Ai\Catalog\ProductAgentSchema;
use App\Ai\Tools\Products\CreateProductTool;
use App\Ai\Tools\Products\DeleteProductTool;
use App\Ai\Tools\Products\GetProductSchemaTool;
use App\Ai\Tools\Products\GetProductTool;
use App\Ai\Tools\Products\LookupProductsTool;
use App\Ai\Tools\Products\ProposeProductListFilterTool;
use App\Ai\Tools\Products\ResolveProductLookupsTool;
use App\Ai\Tools\Products\UpdateProductTool;
use App\Ai\Tools\QueryProductsTool;
use App\Services\Product\ProductService;
use Laravel\Ai\Contracts\Tool;

class ProductToolRegistry
{
    /**
     * @return array<int, Tool>
     */
    public function instances(AiAssistantContext $context): array
    {
        return [
            new GetProductSchemaTool(app(ProductAgentSchema::class)),
            new QueryProductsTool($context),
            new LookupProductsTool,
            new GetProductTool($context),
            new ResolveProductLookupsTool(app(ProductLookupResolver::class)),
            new CreateProductTool(
                app(ProductPayloadValidator::class),
                app(ProductLookupResolver::class),
                app(ProductService::class),
            ),
            new UpdateProductTool(
                $context,
                app(ProductPayloadValidator::class),
                app(ProductLookupResolver::class),
                app(ProductService::class),
            ),
            new DeleteProductTool($context),
            new ProposeProductListFilterTool,
        ];
    }
}
