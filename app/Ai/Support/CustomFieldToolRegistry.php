<?php

namespace App\Ai\Support;

use App\Ai\Catalog\CustomFieldAgentSchema;
use App\Ai\Tools\CustomFields\CreateCustomFieldTool;
use App\Ai\Tools\CustomFields\DeleteCustomFieldTool;
use App\Ai\Tools\CustomFields\GetCustomFieldSchemaTool;
use App\Ai\Tools\CustomFields\QueryCustomFieldsTool;
use App\Ai\Tools\CustomFields\UpdateCustomFieldTool;
use Laravel\Ai\Contracts\Tool;

class CustomFieldToolRegistry
{
    /**
     * @return array<int, Tool>
     */
    public function instances(AiAssistantContext $context): array
    {
        return [
            new GetCustomFieldSchemaTool(app(CustomFieldAgentSchema::class)),
            new QueryCustomFieldsTool,
            new CreateCustomFieldTool,
            new UpdateCustomFieldTool($context),
            new DeleteCustomFieldTool($context),
        ];
    }
}
