<?php

namespace App\Ai\Support;

use App\Ai\Catalog\StatusDefinitionAgentSchema;
use App\Ai\Tools\StatusDefinitions\CreateStatusDefinitionTool;
use App\Ai\Tools\StatusDefinitions\DeleteStatusDefinitionTool;
use App\Ai\Tools\StatusDefinitions\GetStatusDefinitionSchemaTool;
use App\Ai\Tools\StatusDefinitions\QueryStatusDefinitionsTool;
use App\Ai\Tools\StatusDefinitions\UpdateStatusDefinitionTool;
use Laravel\Ai\Contracts\Tool;

class StatusDefinitionToolRegistry
{
    /**
     * @return array<int, Tool>
     */
    public function instances(AiAssistantContext $context): array
    {
        return [
            new GetStatusDefinitionSchemaTool(app(StatusDefinitionAgentSchema::class)),
            new QueryStatusDefinitionsTool,
            new CreateStatusDefinitionTool,
            new UpdateStatusDefinitionTool($context),
            new DeleteStatusDefinitionTool($context),
        ];
    }
}
