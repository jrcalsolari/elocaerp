<?php

namespace App\Ai\Support;

use App\Ai\Catalog\ChartOfAccountAgentSchema;
use App\Ai\Tools\ChartOfAccounts\CreateChartOfAccountTool;
use App\Ai\Tools\ChartOfAccounts\DeleteChartOfAccountTool;
use App\Ai\Tools\ChartOfAccounts\GetChartOfAccountSchemaTool;
use App\Ai\Tools\ChartOfAccounts\QueryChartOfAccountsTool;
use App\Ai\Tools\ChartOfAccounts\UpdateChartOfAccountTool;
use Laravel\Ai\Contracts\Tool;

class ChartOfAccountToolRegistry
{
    /**
     * @return array<int, Tool>
     */
    public function instances(AiAssistantContext $context): array
    {
        return [
            new GetChartOfAccountSchemaTool(app(ChartOfAccountAgentSchema::class)),
            new QueryChartOfAccountsTool,
            new CreateChartOfAccountTool,
            new UpdateChartOfAccountTool($context),
            new DeleteChartOfAccountTool($context),
        ];
    }
}
