<?php

namespace App\Ai\Support;

use App\Ai\Catalog\CostCenterAgentSchema;
use App\Ai\Tools\CostCenters\CreateCostCenterTool;
use App\Ai\Tools\CostCenters\GetCostCenterSchemaTool;
use App\Ai\Tools\CostCenters\QueryCostCentersTool;
use App\Ai\Tools\CostCenters\UpdateCostCenterTool;
use Laravel\Ai\Contracts\Tool;

class CostCenterToolRegistry
{
    /**
     * @return array<int, Tool>
     */
    public function instances(AiAssistantContext $context): array
    {
        return [
            new GetCostCenterSchemaTool(app(CostCenterAgentSchema::class)),
            new QueryCostCentersTool,
            new CreateCostCenterTool,
            new UpdateCostCenterTool($context),
        ];
    }
}
