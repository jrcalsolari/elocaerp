<?php

namespace App\Ai\Tools\Cockpit;

use App\Ai\Support\ScreenAgentRegistry;
use App\Ai\Tools\Concerns\AuthorizesErpTool;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use Stringable;

class ListScreenAgentsTool implements Tool
{
    use AuthorizesErpTool;

    public function __construct(
        private readonly ScreenAgentRegistry $registry,
    ) {}

    public function description(): Stringable|string
    {
        return 'Lista agentes especializados das telas do ERP disponíveis para delegação. '
            .'Use antes de DelegateToScreenAgentTool quando não souber qual agente encaminhar '
            .'(ex.: parceiros/clientes → partners; Implanter Agent/implantação NF-e → activation).';
    }

    public function handle(Request $request): Stringable|string
    {
        if ($error = $this->checkPermission('ai.use')) {
            return $error;
        }

        return $this->json([
            'agents' => $this->registry->catalog(),
        ]);
    }

    public function schema(JsonSchema $schema): array
    {
        return [];
    }
}
