<?php

namespace App\Ai\Support;

use App\Ai\Tools\FinancialDre\GetDreDashboardTool;
use App\Ai\Tools\FinancialDre\ProposeDreFiltersTool;
use App\Services\Financial\DreService;
use Laravel\Ai\Contracts\Tool;

class DreToolRegistry
{
    /**
     * @return array<int, Tool>
     */
    public function instances(AiAssistantContext $context): array
    {
        return [
            new GetDreDashboardTool($context, app(DreService::class)),
            new ProposeDreFiltersTool,
        ];
    }
}
