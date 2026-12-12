<?php

namespace App\Ai\Tools\InterstateRates;

use App\Ai\Catalog\FiscalInterstateRateAgentSchema;
use App\Ai\Tools\Concerns\AuthorizesErpTool;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use Stringable;

class GetInterstateRateSchemaTool implements Tool
{
    use AuthorizesErpTool;

    public function __construct(
        private readonly FiscalInterstateRateAgentSchema $schema,
    ) {}

    public function description(): Stringable|string
    {
        return 'Retorna o schema oficial de alíquotas interestaduais e tools disponíveis. '
            .'Consulte na primeira mensagem ou antes de create/update.';
    }

    public function handle(Request $request): Stringable|string
    {
        if ($error = $this->checkPermission('fiscal.interstate_rates.view')) {
            return $error;
        }

        return $this->json($this->schema->build());
    }

    public function schema(JsonSchema $schema): array
    {
        return [];
    }
}
