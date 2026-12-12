<?php

namespace App\Ai\Support;

use App\Ai\Catalog\ServiceAgentSchema;
use App\Ai\Tools\ServiceActivities\CreateServiceActivityTool;
use App\Ai\Tools\ServiceActivities\LookupServiceActivitiesTool;
use App\Ai\Tools\ServiceActivities\QueryServiceActivitiesTool;
use App\Ai\Tools\Services\CreateServiceTool;
use App\Ai\Tools\Services\DeleteServiceTool;
use App\Ai\Tools\Services\GetServiceSchemaTool;
use App\Ai\Tools\Services\GetServiceTool;
use App\Ai\Tools\Services\LookupServicesTool;
use App\Ai\Tools\Services\ProposeServiceListFilterTool;
use App\Ai\Tools\Services\QueryServicesTool;
use App\Ai\Tools\Services\ResolveServiceLookupsTool;
use App\Ai\Tools\Services\UpdateServiceTool;
use App\Services\Product\ProductService;
use Laravel\Ai\Contracts\Tool;

class ServiceToolRegistry
{
    /**
     * @return array<int, Tool>
     */
    public function instances(AiAssistantContext $context): array
    {
        return [
            new GetServiceSchemaTool(app(ServiceAgentSchema::class)),
            new QueryServicesTool($context),
            new LookupServicesTool,
            new GetServiceTool($context),
            new ResolveServiceLookupsTool(app(ServiceLookupResolver::class)),
            new CreateServiceTool(
                app(ServicePayloadValidator::class),
                app(ServiceLookupResolver::class),
                app(ProductService::class),
            ),
            new UpdateServiceTool(
                $context,
                app(ServicePayloadValidator::class),
                app(ServiceLookupResolver::class),
                app(ProductService::class),
            ),
            new DeleteServiceTool($context),
            new ProposeServiceListFilterTool,
            new QueryServiceActivitiesTool,
            new LookupServiceActivitiesTool,
            new CreateServiceActivityTool(
                app(ServiceActivityPayloadValidator::class),
            ),
        ];
    }
}
