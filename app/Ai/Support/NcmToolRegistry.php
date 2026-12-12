<?php

namespace App\Ai\Support;

use App\Ai\Catalog\NcmAgentSchema;
use App\Ai\Tools\Ncms\CreateNcmTool;
use App\Ai\Tools\Ncms\DeleteNcmTool;
use App\Ai\Tools\Ncms\GetNcmSchemaTool;
use App\Ai\Tools\Ncms\LookupNcmsTool;
use App\Ai\Tools\Ncms\QueryNcmsTool;
use App\Ai\Tools\Ncms\SyncNcmsTool;
use App\Ai\Tools\Ncms\UpdateNcmTool;
use App\Services\Fiscal\NcmSyncService;
use App\Services\Integrations\BrasilApiNcmService;
use Laravel\Ai\Contracts\Tool;

class NcmToolRegistry
{
    /**
     * @return array<int, Tool>
     */
    public function instances(AiAssistantContext $context): array
    {
        return [
            new GetNcmSchemaTool(app(NcmAgentSchema::class)),
            new QueryNcmsTool,
            new LookupNcmsTool,
            new CreateNcmTool(
                app(NcmPayloadValidator::class),
                app(BrasilApiNcmService::class),
            ),
            new UpdateNcmTool($context, app(NcmPayloadValidator::class)),
            new DeleteNcmTool($context),
            new SyncNcmsTool(app(NcmSyncService::class)),
        ];
    }
}
