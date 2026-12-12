<?php

namespace App\Ai\Support;

use App\Ai\Catalog\PartnerAgentSchema;
use App\Ai\Catalog\PartnerFieldCatalog;
use App\Ai\Tools\CreatePartnerTool;
use App\Ai\Tools\DeletePartnerTool;
use App\Ai\Tools\GetPartnerInsightsTool;
use App\Ai\Tools\GetPartnerProfileTool;
use App\Ai\Tools\GetPartnerSchemaTool;
use App\Ai\Tools\LookupCepTool;
use App\Ai\Tools\LookupCnpjTool;
use App\Ai\Tools\LookupPartnersTool;
use App\Ai\Tools\ProposeListFilterTool;
use App\Ai\Tools\QueryPartnersTool;
use App\Ai\Tools\ResolveLookupsTool;
use App\Ai\Tools\UpdatePartnerTool;
use App\Services\Partner\PartnerInsightService;
use App\Services\Partner\PartnerService;
use Laravel\Ai\Contracts\Tool;

class PartnerToolRegistry
{
    /**
     * Tools de parceiros reutilizadas pelo drawer e pela assistente de voz.
     *
     * @return array<int, Tool>
     */
    public function instances(AiAssistantContext $context, bool $includeListFilter = false): array
    {
        $tools = [
            new GetPartnerSchemaTool($context, app(PartnerAgentSchema::class)),
            new LookupCnpjTool($context),
            new LookupCepTool($context),
            new ResolveLookupsTool($context, app(PartnerLookupResolver::class)),
            new LookupPartnersTool($context),
            new QueryPartnersTool($context, app(PartnerService::class)),
            new GetPartnerProfileTool($context, app(PartnerFieldCatalog::class)),
            new GetPartnerInsightsTool($context, app(PartnerInsightService::class)),
            new CreatePartnerTool(
                $context,
                app(PartnerPayloadValidator::class),
                app(PartnerLookupResolver::class),
                app(PartnerService::class),
            ),
            new UpdatePartnerTool(
                $context,
                app(PartnerPayloadValidator::class),
                app(PartnerLookupResolver::class),
                app(PartnerPartialUpdateMerger::class),
                app(PartnerService::class),
            ),
            new DeletePartnerTool($context),
        ];

        if ($includeListFilter) {
            $tools[] = new ProposeListFilterTool($context);
        }

        return $tools;
    }
}
