<?php

namespace App\Ai\Tools\FinancialSettlements;

use App\Ai\Catalog\SettlementAgentSchema;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use Stringable;

class GetSettlementSchemaTool implements Tool
{
    public function __construct(
        private readonly SettlementAgentSchema $schema,
    ) {}

    public function description(): Stringable|string
    {
        return 'Catálogo de tools da tela de baixas financeiras.';
    }

    public function handle(Request $request): Stringable|string
    {
        return json_encode($this->schema->build(), JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
    }

    public function schema(JsonSchema $schema): array
    {
        return [];
    }
}
