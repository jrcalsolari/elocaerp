<?php

namespace App\Ai\Support;

use App\Ai\Catalog\SettlementAgentSchema;
use App\Ai\Tools\FinancialSettlements\GetSettlementSchemaTool;
use App\Ai\Tools\FinancialSettlements\GetSettlementSummaryTool;
use App\Ai\Tools\FinancialSettlements\GetSettlementTool;
use App\Ai\Tools\FinancialSettlements\QuerySettlementsTool;
use App\Ai\Tools\FinancialSettlements\ReverseFinancialSettlementTool;
use App\Ai\Tools\FinancialTitles\QueryFinancialTitlesTool;
use App\Ai\Tools\FinancialTitles\SettleFinancialTitleTool;
use App\Ai\Tools\ProposeListFilterTool;
use App\Services\Financial\SettlementService;
use App\Services\Financial\SettlementSummaryService;
use Laravel\Ai\Contracts\Tool;

class SettlementToolRegistry
{
    /**
     * @return array<int, Tool>
     */
    public function instances(AiAssistantContext $context, bool $includeListFilter = false): array
    {
        $tools = [
            new GetSettlementSchemaTool(app(SettlementAgentSchema::class)),
            new QuerySettlementsTool,
            new GetSettlementTool($context),
            new GetSettlementSummaryTool(app(SettlementSummaryService::class)),
            new SettleFinancialTitleTool($context, app(SettlementService::class)),
            new ReverseFinancialSettlementTool($context, app(SettlementService::class)),
        ];

        if ($context->isBankReconciliationContext()) {
            $tools[] = new QueryFinancialTitlesTool($context, app(FinancialTitleAgentQuery::class));
        }

        if ($includeListFilter) {
            $tools[] = new ProposeListFilterTool($context);
        }

        return $tools;
    }
}
