<?php

namespace App\Ai\Support;

use App\Ai\Catalog\ServiceActivityAgentSchema;
use App\Ai\Tools\ServiceActivities\CreateServiceActivityTool;
use App\Ai\Tools\ServiceActivities\DeleteServiceActivityTool;
use App\Ai\Tools\ServiceActivities\GetServiceActivitySchemaTool;
use App\Ai\Tools\ServiceActivities\LookupLc116Tool;
use App\Ai\Tools\ServiceActivities\LookupServiceActivitiesTool;
use App\Ai\Tools\ServiceActivities\ProposeServiceActivityListFilterTool;
use App\Ai\Tools\ServiceActivities\QueryServiceActivitiesTool;
use App\Ai\Tools\ServiceActivities\UpdateServiceActivityTool;
use Laravel\Ai\Contracts\Tool;

class ServiceActivityToolRegistry
{
    /**
     * @return array<int, Tool>
     */
    public function instances(AiAssistantContext $context): array
    {
        return [
            new GetServiceActivitySchemaTool(app(ServiceActivityAgentSchema::class)),
            new QueryServiceActivitiesTool,
            new LookupServiceActivitiesTool,
            new LookupLc116Tool,
            new CreateServiceActivityTool(app(ServiceActivityPayloadValidator::class)),
            new UpdateServiceActivityTool($context, app(ServiceActivityPayloadValidator::class)),
            new DeleteServiceActivityTool($context),
            new ProposeServiceActivityListFilterTool,
        ];
    }
}
