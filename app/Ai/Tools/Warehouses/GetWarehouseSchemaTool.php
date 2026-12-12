<?php

namespace App\Ai\Tools\Warehouses;

use App\Ai\Catalog\WarehouseAgentSchema;
use App\Ai\Tools\Concerns\AuthorizesErpTool;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use Stringable;

class GetWarehouseSchemaTool implements Tool
{
    use AuthorizesErpTool;

    public function __construct(
        private readonly WarehouseAgentSchema $schema,
    ) {}

    public function description(): Stringable|string
    {
        return 'Retorna o schema oficial de cadastro de depósitos, regras e tools disponíveis. '
            .'Consulte na primeira mensagem ou antes de create/update.';
    }

    public function handle(Request $request): Stringable|string
    {
        if ($error = $this->checkPermission('stock.view')) {
            return $error;
        }

        return $this->json($this->schema->build());
    }

    public function schema(JsonSchema $schema): array
    {
        return [];
    }
}
