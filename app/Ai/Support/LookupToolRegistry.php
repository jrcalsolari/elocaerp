<?php

namespace App\Ai\Support;

use App\Ai\Catalog\LookupAgentSchema;
use App\Ai\Tools\Lookups\CreateLookupTool;
use App\Ai\Tools\Lookups\DeleteLookupTool;
use App\Ai\Tools\Lookups\GetLookupSchemaTool;
use App\Ai\Tools\Lookups\QueryLookupsTool;
use App\Ai\Tools\Lookups\UpdateLookupTool;
use Laravel\Ai\Contracts\Tool;

class LookupToolRegistry
{
    /**
     * @return array<int, Tool>
     */
    public function instances(AiAssistantContext $context): array
    {
        return [
            new GetLookupSchemaTool($context, app(LookupAgentSchema::class)),
            new QueryLookupsTool($context),
            new CreateLookupTool($context),
            new UpdateLookupTool($context),
            new DeleteLookupTool($context),
        ];
    }
}
