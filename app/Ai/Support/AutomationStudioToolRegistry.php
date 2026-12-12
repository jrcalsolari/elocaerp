<?php

declare(strict_types=1);

namespace App\Ai\Support;

use App\Ai\Tools\AutomationStudio\CreateAutomationAgentTool;
use App\Ai\Tools\AutomationStudio\CreateAutomationFlowTool;
use App\Ai\Tools\AutomationStudio\GetAutomationStudioSchemaTool;
use App\Ai\Tools\AutomationStudio\ListAutomationStudioTool;
use App\Ai\Tools\AutomationStudio\UpdateAutomationFlowTool;
use App\Services\Automation\AgentManagementService;
use App\Services\Automation\FlowManagementService;
use Laravel\Ai\Contracts\Tool;

class AutomationStudioToolRegistry
{
    /**
     * @return array<int, Tool>
     */
    public function instances(): array
    {
        return [
            new GetAutomationStudioSchemaTool,
            new ListAutomationStudioTool,
            new CreateAutomationAgentTool(app(AgentManagementService::class)),
            new CreateAutomationFlowTool(app(FlowManagementService::class)),
            new UpdateAutomationFlowTool(app(FlowManagementService::class)),
        ];
    }
}
