<?php

declare(strict_types=1);

namespace App\Ai\Support;

use App\Ai\Catalog\TaxGroupAgentSchema;
use App\Ai\Tools\Activation\GetActivationCompanyProfileTool;
use App\Ai\Tools\Activation\GetActivationFiscalAnalysisTool;
use App\Ai\Tools\Activation\ProposeActivationFiscalAdjustmentsTool;
use App\Ai\Tools\TaxGroups\GetTaxGroupSchemaTool;
use App\Ai\Tools\TaxGroups\GetTaxGroupTool;
use App\Ai\Tools\TaxGroups\QueryTaxGroupsTool;
use App\Services\Activation\ActivationFiscalProposalUpsertService;
use App\Services\Fiscal\TaxGroupRulesService;
use Laravel\Ai\Contracts\Tool;

class ActivationFiscalToolRegistry
{
    /**
     * @return array<int, Tool>
     */
    public function instances(AiAssistantContext $context): array
    {
        return [
            new GetActivationFiscalAnalysisTool($context),
            new GetActivationCompanyProfileTool($context),
            new GetTaxGroupSchemaTool(app(TaxGroupAgentSchema::class)),
            new QueryTaxGroupsTool($context),
            new GetTaxGroupTool($context, app(TaxGroupRulesService::class)),
            new ProposeActivationFiscalAdjustmentsTool(
                $context,
                app(ActivationFiscalProposalUpsertService::class),
                app(TaxGroupPayloadValidator::class),
            ),
        ];
    }
}
