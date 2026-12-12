<?php

namespace App\Ai\Support;

use App\Ai\Catalog\TaxGroupAgentSchema;
use App\Ai\Tools\TaxGroups\CreateTaxGroupTool;
use App\Ai\Tools\TaxGroups\DeleteTaxGroupTool;
use App\Ai\Tools\TaxGroups\GetTaxGroupSchemaTool;
use App\Ai\Tools\TaxGroups\GetTaxGroupTool;
use App\Ai\Tools\TaxGroups\ProposeTaxGroupListFilterTool;
use App\Ai\Tools\TaxGroups\QueryTaxGroupsTool;
use App\Ai\Tools\TaxGroups\SimulateFiscalTaxesTool;
use App\Ai\Tools\TaxGroups\UpdateTaxGroupRulesTool;
use App\Ai\Tools\TaxGroups\UpdateTaxGroupTool;
use App\Services\Fiscal\TaxGroupRulesService;
use Laravel\Ai\Contracts\Tool;

class TaxGroupToolRegistry
{
    /**
     * @return array<int, Tool>
     */
    public function instances(AiAssistantContext $context): array
    {
        return [
            new GetTaxGroupSchemaTool(app(TaxGroupAgentSchema::class)),
            new QueryTaxGroupsTool,
            new GetTaxGroupTool($context, app(TaxGroupRulesService::class)),
            new CreateTaxGroupTool(
                app(TaxGroupPayloadValidator::class),
                app(TaxGroupRulesService::class),
            ),
            new UpdateTaxGroupTool(
                $context,
                app(TaxGroupPayloadValidator::class),
                app(TaxGroupRulesService::class),
            ),
            new UpdateTaxGroupRulesTool(
                $context,
                app(TaxGroupPayloadValidator::class),
                app(TaxGroupRulesService::class),
            ),
            new DeleteTaxGroupTool($context),
            new ProposeTaxGroupListFilterTool,
            new SimulateFiscalTaxesTool,
        ];
    }
}
