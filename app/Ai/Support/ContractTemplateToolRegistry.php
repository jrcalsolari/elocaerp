<?php

namespace App\Ai\Support;

use App\Ai\Catalog\ContractTemplateAgentSchema;
use App\Ai\Tools\ContractTemplates\CreateContractTemplateTool;
use App\Ai\Tools\ContractTemplates\DeleteContractTemplateTool;
use App\Ai\Tools\ContractTemplates\GetContractTemplateSchemaTool;
use App\Ai\Tools\ContractTemplates\QueryContractTemplatesTool;
use App\Ai\Tools\ContractTemplates\UpdateContractTemplateTool;
use Laravel\Ai\Contracts\Tool;

class ContractTemplateToolRegistry
{
    /**
     * @return array<int, Tool>
     */
    public function instances(AiAssistantContext $context): array
    {
        return [
            new GetContractTemplateSchemaTool(app(ContractTemplateAgentSchema::class)),
            new QueryContractTemplatesTool,
            new CreateContractTemplateTool(app(ContractTemplatePayloadValidator::class)),
            new UpdateContractTemplateTool($context, app(ContractTemplatePayloadValidator::class)),
            new DeleteContractTemplateTool($context),
        ];
    }
}
