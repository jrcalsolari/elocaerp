<?php

namespace App\Ai\Support;

use App\Ai\Catalog\FiscalInterstateRateAgentSchema;
use App\Ai\Tools\InterstateRates\CreateInterstateRateTool;
use App\Ai\Tools\InterstateRates\DeleteInterstateRateTool;
use App\Ai\Tools\InterstateRates\GetInterstateRateSchemaTool;
use App\Ai\Tools\InterstateRates\QueryInterstateRatesTool;
use App\Ai\Tools\InterstateRates\SyncInterstateRatesTool;
use App\Ai\Tools\InterstateRates\UpdateInterstateRateTool;
use App\Services\Fiscal\FiscalCatalogSyncService;
use Laravel\Ai\Contracts\Tool;

class FiscalInterstateRateToolRegistry
{
    /**
     * @return array<int, Tool>
     */
    public function instances(AiAssistantContext $context): array
    {
        return [
            new GetInterstateRateSchemaTool(app(FiscalInterstateRateAgentSchema::class)),
            new QueryInterstateRatesTool,
            new CreateInterstateRateTool(app(FiscalInterstateRatePayloadValidator::class)),
            new UpdateInterstateRateTool($context, app(FiscalInterstateRatePayloadValidator::class)),
            new DeleteInterstateRateTool($context),
            new SyncInterstateRatesTool(app(FiscalCatalogSyncService::class)),
        ];
    }
}
