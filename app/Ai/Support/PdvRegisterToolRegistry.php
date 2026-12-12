<?php

namespace App\Ai\Support;

use App\Ai\Catalog\PdvRegisterAgentSchema;
use App\Ai\Tools\PdvRegisters\CreatePdvRegisterTool;
use App\Ai\Tools\PdvRegisters\DeletePdvRegisterTool;
use App\Ai\Tools\PdvRegisters\GetPdvRegisterSchemaTool;
use App\Ai\Tools\PdvRegisters\QueryPdvRegistersTool;
use App\Ai\Tools\PdvRegisters\UpdatePdvRegisterTool;
use Laravel\Ai\Contracts\Tool;

class PdvRegisterToolRegistry
{
    /**
     * @return array<int, Tool>
     */
    public function instances(AiAssistantContext $context): array
    {
        return [
            new GetPdvRegisterSchemaTool(app(PdvRegisterAgentSchema::class)),
            new QueryPdvRegistersTool,
            new CreatePdvRegisterTool,
            new UpdatePdvRegisterTool($context),
            new DeletePdvRegisterTool($context),
        ];
    }
}
