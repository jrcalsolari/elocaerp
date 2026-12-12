<?php

namespace App\Ai\Support;

use App\Ai\Tools\FinancialCashFlow\GetCashFlowDashboardTool;
use App\Ai\Tools\FinancialCashFlow\ProposeCashFlowFiltersTool;
use App\Services\Financial\CashFlowDashboardService;
use Laravel\Ai\Contracts\Tool;

class CashFlowToolRegistry
{
    /**
     * @return array<int, Tool>
     */
    public function instances(AiAssistantContext $context): array
    {
        return [
            new GetCashFlowDashboardTool($context, app(CashFlowDashboardService::class)),
            new ProposeCashFlowFiltersTool,
        ];
    }
}
