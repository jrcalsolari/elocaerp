<?php

declare(strict_types=1);

namespace App\Ai\Tools\Automation;

use App\Models\Agent;
use App\Models\CommercialDocument;
use App\Models\FinancialTitle;
use App\Models\FiscalDocument;
use App\Services\Automation\CatalogAgentFactsResolver;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use Stringable;

final class GetCatalogAgentFactsTool implements Tool
{
    public function __construct(
        private readonly CatalogAgentFactsResolver $facts,
        private readonly Agent $workflowAgent,
        private readonly ?CommercialDocument $document,
        private readonly ?FinancialTitle $financialTitle,
        private readonly ?FiscalDocument $fiscalDocument,
    ) {}

    public function description(): Stringable|string
    {
        return 'Lista nomeada de pendências do cargo de catálogo atual (contagem, até 5 exemplos com número, cliente, responsável, dias, etc.). '
            .'Chame sempre no início da missão. Contagens do cockpit (GetTicketStatsTool, GetCockpitTabMetricsTool) não substituem esta ferramenta '
            .'quando a missão pede quais registros estão afetados.';
    }

    public function handle(Request $request): Stringable|string
    {
        $result = $this->facts->resolveForAgent(
            $this->workflowAgent,
            $this->document,
            $this->financialTitle,
            $this->fiscalDocument,
        );

        if ($result === null) {
            return json_encode([
                'error' => 'Este cargo não possui chave de catálogo com fatos nomeados. Use as ferramentas de cockpit.',
            ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
        }

        return json_encode($result->toArray(), JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
    }

    public function schema(JsonSchema $schema): array
    {
        return [];
    }
}
