<?php

declare(strict_types=1);

namespace App\Ai\Support;

use App\Ai\Tools\Activation\GetActivationProjectSnapshotTool;
use App\Services\Activation\ActivationProjectAdvisorService;
use App\Services\Activation\ActivationProjectInsightsService;
use App\Services\Activation\ActivationReadinessService;
use Laravel\Ai\Contracts\Tool;

class ActivationToolRegistry
{
    /**
     * @return array<int, Tool>
     */
    public function instances(AiAssistantContext $context): array
    {
        return [
            new GetActivationProjectSnapshotTool(
                $context,
                app(ActivationProjectInsightsService::class),
                app(ActivationReadinessService::class),
                app(ActivationProjectAdvisorService::class),
            ),
        ];
    }
}
