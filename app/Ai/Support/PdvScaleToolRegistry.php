<?php

namespace App\Ai\Support;

use App\Ai\Catalog\PdvScaleAgentSchema;
use App\Ai\Tools\PdvScales\CreatePdvScaleChannelTool;
use App\Ai\Tools\PdvScales\CreatePdvScaleTool;
use App\Ai\Tools\PdvScales\DeletePdvScaleChannelTool;
use App\Ai\Tools\PdvScales\DeletePdvScaleTool;
use App\Ai\Tools\PdvScales\GetPdvScaleSchemaTool;
use App\Ai\Tools\PdvScales\QueryPdvScalesTool;
use App\Ai\Tools\PdvScales\UpdatePdvScaleTool;
use Laravel\Ai\Contracts\Tool;

class PdvScaleToolRegistry
{
    /**
     * @return array<int, Tool>
     */
    public function instances(AiAssistantContext $context): array
    {
        return [
            new GetPdvScaleSchemaTool(app(PdvScaleAgentSchema::class)),
            new QueryPdvScalesTool,
            new CreatePdvScaleTool,
            new UpdatePdvScaleTool($context),
            new DeletePdvScaleTool($context),
            new CreatePdvScaleChannelTool($context),
            new DeletePdvScaleChannelTool,
        ];
    }
}
