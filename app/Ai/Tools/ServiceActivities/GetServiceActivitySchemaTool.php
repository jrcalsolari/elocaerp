<?php

namespace App\Ai\Tools\ServiceActivities;

use App\Ai\Catalog\ServiceActivityAgentSchema;
use App\Ai\Tools\Concerns\AuthorizesErpTool;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use Stringable;

class GetServiceActivitySchemaTool implements Tool
{
    use AuthorizesErpTool;

    public function __construct(
        private readonly ServiceActivityAgentSchema $schema,
    ) {}

    public function description(): Stringable|string
    {
        return 'Retorna o schema oficial de atividades de serviço fiscal (LC 116, ISS, NBS). '
            .'Consulte na primeira mensagem ou antes de create/update.';
    }

    public function handle(Request $request): Stringable|string
    {
        if ($error = $this->checkPermission('fiscal.service_activities.view')) {
            return $error;
        }

        return $this->json($this->schema->build());
    }

    public function schema(JsonSchema $schema): array
    {
        return [];
    }
}
