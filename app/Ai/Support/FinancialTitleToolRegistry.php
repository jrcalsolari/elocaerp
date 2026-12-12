<?php

namespace App\Ai\Support;

use App\Ai\Catalog\FinancialTitleAgentSchema;
use App\Ai\Tools\FinancialTitles\CancelFinancialTitleTool;
use App\Ai\Tools\FinancialTitles\CreateFinancialTitleTool;
use App\Ai\Tools\FinancialTitles\GetFinancialTitleSchemaTool;
use App\Ai\Tools\FinancialTitles\GetFinancialTitleSummaryTool;
use App\Ai\Tools\FinancialTitles\GetFinancialTitleTool;
use App\Ai\Tools\FinancialTitles\QueryFinancialTitlesTool;
use App\Ai\Tools\FinancialTitles\SettleFinancialTitleTool;
use App\Ai\Tools\FinancialTitles\UpdateFinancialTitleTool;
use App\Ai\Tools\ProposeListFilterTool;
use App\Services\Financial\FinancialTitleService;
use App\Services\Financial\FinancialTitleSummaryService;
use App\Services\Financial\SettlementService;
use Laravel\Ai\Contracts\Tool;

class FinancialTitleToolRegistry
{
    /**
     * @return array<int, Tool>
     */
    public function instances(AiAssistantContext $context, bool $includeListFilter = false): array
    {
        $tools = [
            new GetFinancialTitleSchemaTool(app(FinancialTitleAgentSchema::class)),
            new QueryFinancialTitlesTool($context, app(FinancialTitleAgentQuery::class)),
            new GetFinancialTitleTool($context),
            new GetFinancialTitleSummaryTool(
                $context,
                app(FinancialTitleAgentQuery::class),
                app(FinancialTitleSummaryService::class),
            ),
            new CreateFinancialTitleTool($context, app(FinancialTitleService::class)),
            new UpdateFinancialTitleTool($context, app(FinancialTitleService::class)),
            new CancelFinancialTitleTool($context),
            new SettleFinancialTitleTool($context, app(SettlementService::class)),
        ];

        if ($includeListFilter) {
            $tools[] = new ProposeListFilterTool($context);
        }

        return $tools;
    }
}
