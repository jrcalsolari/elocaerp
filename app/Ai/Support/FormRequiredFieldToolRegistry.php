<?php

namespace App\Ai\Support;

use App\Ai\Catalog\FormRequiredFieldAgentSchema;
use App\Ai\Tools\FormRequiredFields\GetFormRequiredFieldsTool;
use App\Ai\Tools\FormRequiredFields\SetFormRequiredFieldTool;
use App\Services\Form\FormRequiredFieldService;
use Laravel\Ai\Contracts\Tool;

class FormRequiredFieldToolRegistry
{
    /**
     * @return array<int, Tool>
     */
    public function instances(AiAssistantContext $context): array
    {
        return [
            new GetFormRequiredFieldsTool(
                app(FormRequiredFieldAgentSchema::class),
                app(FormRequiredFieldService::class),
                $context,
            ),
            new SetFormRequiredFieldTool(
                app(FormRequiredFieldService::class),
                $context,
            ),
        ];
    }
}
