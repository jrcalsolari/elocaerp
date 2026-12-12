<?php

namespace App\Ai\Support;

use App\Ai\Catalog\FinancialAccountAgentSchema;
use App\Ai\Tools\FinancialAccounts\CreateFinancialAccountTool;
use App\Ai\Tools\FinancialAccounts\DeleteFinancialAccountTool;
use App\Ai\Tools\FinancialAccounts\GetFinancialAccountSchemaTool;
use App\Ai\Tools\FinancialAccounts\QueryFinancialAccountsTool;
use App\Ai\Tools\FinancialAccounts\UpdateFinancialAccountTool;
use Laravel\Ai\Contracts\Tool;

class FinancialAccountToolRegistry
{
    /**
     * @return array<int, Tool>
     */
    public function instances(AiAssistantContext $context): array
    {
        return [
            new GetFinancialAccountSchemaTool(app(FinancialAccountAgentSchema::class)),
            new QueryFinancialAccountsTool,
            new CreateFinancialAccountTool,
            new UpdateFinancialAccountTool($context),
            new DeleteFinancialAccountTool($context),
        ];
    }
}
