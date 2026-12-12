<?php

namespace App\Ai\Support;

use App\Ai\Catalog\PdvSettingsAgentSchema;
use App\Ai\Tools\PdvSettings\GetPdvSettingsTool;
use App\Ai\Tools\PdvSettings\UpdatePdvSettingsTool;
use App\Services\Platform\PdvSettingService;
use Laravel\Ai\Contracts\Tool;

class PdvSettingsToolRegistry
{
    /**
     * @return array<int, Tool>
     */
    public function instances(AiAssistantContext $context): array
    {
        return [
            new GetPdvSettingsTool(
                app(PdvSettingsAgentSchema::class),
                app(PdvSettingService::class),
            ),
            new UpdatePdvSettingsTool(app(PdvSettingService::class)),
        ];
    }
}
