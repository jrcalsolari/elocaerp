<?php

namespace App\Ai\Support;

use App\Ai\Catalog\OperationNatureAgentSchema;
use App\Ai\Tools\OperationNatures\CreateOperationNatureTool;
use App\Ai\Tools\OperationNatures\DeleteOperationNatureTool;
use App\Ai\Tools\OperationNatures\GetOperationNatureSchemaTool;
use App\Ai\Tools\OperationNatures\LookupOperationNaturesTool;
use App\Ai\Tools\OperationNatures\ProposeOperationNatureListFilterTool;
use App\Ai\Tools\OperationNatures\QueryOperationNaturesTool;
use App\Ai\Tools\OperationNatures\UpdateOperationNatureTool;
use Laravel\Ai\Contracts\Tool;

class OperationNatureToolRegistry
{
    /**
     * @return array<int, Tool>
     */
    public function instances(AiAssistantContext $context): array
    {
        return [
            new GetOperationNatureSchemaTool(app(OperationNatureAgentSchema::class)),
            new QueryOperationNaturesTool,
            new LookupOperationNaturesTool,
            new CreateOperationNatureTool(app(OperationNaturePayloadValidator::class)),
            new UpdateOperationNatureTool($context, app(OperationNaturePayloadValidator::class)),
            new DeleteOperationNatureTool($context),
            new ProposeOperationNatureListFilterTool,
        ];
    }
}
