<?php

namespace App\Ai\Tools\PriceTables;

use App\Ai\Catalog\PriceTableAgentSchema;
use App\Ai\Tools\Concerns\AuthorizesErpTool;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use Stringable;

class GetPriceTableSchemaTool implements Tool
{
    use AuthorizesErpTool;

    public function __construct(
        private readonly PriceTableAgentSchema $schema,
    ) {}

    public function description(): Stringable|string
    {
        return 'Retorna schema de tabelas de preço (venda/locação) e itens.';
    }

    public function handle(Request $request): Stringable|string
    {
        if ($error = $this->checkPermission('commercial.price_tables.view')) {
            return $error;
        }

        return $this->json($this->schema->build());
    }

    public function schema(JsonSchema $schema): array
    {
        return [];
    }
}
