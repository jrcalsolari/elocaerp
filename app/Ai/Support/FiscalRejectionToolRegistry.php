<?php

namespace App\Ai\Support;

use App\Ai\Catalog\FiscalRejectionAgentSchema;
use App\Ai\Tools\Branches\UpdateBranchTool;
use App\Ai\Tools\FiscalRejection\ExplainSefazStatusTool;
use App\Ai\Tools\FiscalRejection\GetFiscalRejectionContextTool;
use App\Ai\Tools\FiscalRejection\GetFiscalRejectionSchemaTool;
use App\Ai\Tools\FiscalRejection\ProposeRetransmitFiscalDocumentTool;
use App\Ai\Tools\InterstateRates\UpdateInterstateRateTool;
use App\Ai\Tools\Ncms\UpdateNcmTool;
use App\Ai\Tools\OperationNatures\UpdateOperationNatureTool;
use App\Ai\Tools\Products\UpdateProductTool;
use App\Ai\Tools\TaxGroups\UpdateTaxGroupRulesTool;
use App\Ai\Tools\UpdatePartnerTool;
use App\Services\Fiscal\FiscalDocumentService;
use App\Services\Fiscal\FiscalRejectionContextBuilder;
use App\Services\Fiscal\TaxGroupRulesService;
use App\Services\Organization\BranchService;
use App\Services\Partner\PartnerService;
use App\Services\Product\ProductService;
use App\Support\Fiscal\SefazStatusCatalog;
use Laravel\Ai\Contracts\Tool;

class FiscalRejectionToolRegistry
{
    /**
     * @return array<int, Tool>
     */
    public function instances(AiAssistantContext $context): array
    {
        return [
            new GetFiscalRejectionSchemaTool(app(FiscalRejectionAgentSchema::class)),
            new GetFiscalRejectionContextTool($context, app(FiscalRejectionContextBuilder::class)),
            new ExplainSefazStatusTool(app(SefazStatusCatalog::class)),
            new UpdatePartnerTool(
                $context,
                app(PartnerPayloadValidator::class),
                app(PartnerLookupResolver::class),
                app(PartnerPartialUpdateMerger::class),
                app(PartnerService::class),
            ),
            new UpdateProductTool(
                $context,
                app(ProductPayloadValidator::class),
                app(ProductLookupResolver::class),
                app(ProductService::class),
            ),
            new UpdateBranchTool(
                $context,
                app(BranchPayloadValidator::class),
                app(BranchService::class),
            ),
            new UpdateTaxGroupRulesTool(
                $context,
                app(TaxGroupPayloadValidator::class),
                app(TaxGroupRulesService::class),
            ),
            new UpdateNcmTool(
                $context,
                app(NcmPayloadValidator::class),
            ),
            new UpdateOperationNatureTool(
                $context,
                app(OperationNaturePayloadValidator::class),
            ),
            new UpdateInterstateRateTool(
                $context,
                app(FiscalInterstateRatePayloadValidator::class),
            ),
            new ProposeRetransmitFiscalDocumentTool($context, app(FiscalDocumentService::class)),
        ];
    }
}
