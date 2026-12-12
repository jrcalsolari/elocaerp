<?php

namespace App\Ai\Tools\FinancialTitles;

use App\Ai\Catalog\FinancialTitleAgentSchema;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use Stringable;

class GetFinancialTitleSchemaTool implements Tool
{
    public function __construct(
        private readonly FinancialTitleAgentSchema $schema,
    ) {}

    public function description(): Stringable|string
    {
        return 'Mapa de decisão de contas a receber/pagar: qual tool usar em cada pergunta, o que cada bucket significa e as regras de saldo. Chame se ainda não leu nesta conversa.';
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
