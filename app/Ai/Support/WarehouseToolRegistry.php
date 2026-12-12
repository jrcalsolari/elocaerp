<?php

namespace App\Ai\Support;

use App\Ai\Catalog\WarehouseAgentSchema;
use App\Ai\Tools\Warehouses\CreateWarehouseTool;
use App\Ai\Tools\Warehouses\DeleteWarehouseTool;
use App\Ai\Tools\Warehouses\GetWarehouseSchemaTool;
use App\Ai\Tools\Warehouses\GetWarehouseTool;
use App\Ai\Tools\Warehouses\LookupWarehousesTool;
use App\Ai\Tools\Warehouses\ProposeWarehouseListFilterTool;
use App\Ai\Tools\Warehouses\QueryWarehousesTool;
use App\Ai\Tools\Warehouses\ResolveWarehouseLookupsTool;
use App\Ai\Tools\Warehouses\UpdateWarehouseTool;
use Laravel\Ai\Contracts\Tool;

class WarehouseToolRegistry
{
    /**
     * @return array<int, Tool>
     */
    public function instances(AiAssistantContext $context): array
    {
        return [
            new GetWarehouseSchemaTool(app(WarehouseAgentSchema::class)),
            new QueryWarehousesTool($context),
            new LookupWarehousesTool,
            new GetWarehouseTool($context),
            new ResolveWarehouseLookupsTool(app(WarehouseLookupResolver::class)),
            new CreateWarehouseTool(
                app(WarehousePayloadValidator::class),
                app(WarehouseLookupResolver::class),
            ),
            new UpdateWarehouseTool(
                $context,
                app(WarehousePayloadValidator::class),
                app(WarehouseLookupResolver::class),
            ),
            new DeleteWarehouseTool($context),
            new ProposeWarehouseListFilterTool,
        ];
    }
}
