<?php

namespace App\Ai\Support;

use App\Ai\Catalog\BranchAgentSchema;
use App\Ai\Tools\Branches\CreateBranchTool;
use App\Ai\Tools\Branches\DeleteBranchTool;
use App\Ai\Tools\Branches\GetBranchSchemaTool;
use App\Ai\Tools\Branches\GetBranchTool;
use App\Ai\Tools\Branches\LookupBranchesTool;
use App\Ai\Tools\Branches\ProposeBranchListFilterTool;
use App\Ai\Tools\Branches\QueryBranchesTool;
use App\Ai\Tools\Branches\UpdateBranchTool;
use App\Ai\Tools\LookupCepTool;
use App\Ai\Tools\LookupCnpjTool;
use App\Services\Organization\BranchService;
use Laravel\Ai\Contracts\Tool;

class BranchToolRegistry
{
    /**
     * @return array<int, Tool>
     */
    public function instances(AiAssistantContext $context): array
    {
        return [
            new GetBranchSchemaTool(app(BranchAgentSchema::class)),
            new QueryBranchesTool($context),
            new LookupBranchesTool,
            new GetBranchTool($context),
            new LookupCnpjTool($context),
            new LookupCepTool($context),
            new CreateBranchTool(
                app(BranchPayloadValidator::class),
                app(BranchService::class),
            ),
            new UpdateBranchTool(
                $context,
                app(BranchPayloadValidator::class),
                app(BranchService::class),
            ),
            new DeleteBranchTool($context),
            new ProposeBranchListFilterTool,
        ];
    }
}
