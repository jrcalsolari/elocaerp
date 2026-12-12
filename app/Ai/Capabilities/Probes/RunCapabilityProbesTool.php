<?php

namespace App\Ai\Capabilities\Probes;

use App\Ai\Capabilities\CapabilityScope;
use App\Ai\Tools\Concerns\AuthorizesErpTool;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use Stringable;

/**
 * Executa as verificações determinísticas do contexto atual (somente leitura) e devolve fatos compactos.
 */
class RunCapabilityProbesTool implements Tool
{
    use AuthorizesErpTool;

    public function __construct(
        private readonly CapabilityScope $scope,
        private readonly ProbeRegistry $probes,
    ) {}

    public function description(): Stringable|string
    {
        return 'Roda as verificações determinísticas do contexto atual (registro aberto ou carteira da tela) e devolve, para cada uma: '
            .'probe_ref, label, status (ok|attention), summary, count, amount + amount_class (confirmed|recoverable|saving|estimate|commercial_opportunity), '
            .'facts, records (entity_type, id, label) e assumptions. Também lista o que não pôde ser verificado por falta de permissão. '
            .'Use SEMPRE antes de apresentar achados. Valores e registros vêm daqui — nunca invente.';
    }

    public function handle(Request $request): Stringable|string
    {
        return $this->json($this->probes->run($this->user(), $this->scope));
    }

    public function schema(JsonSchema $schema): array
    {
        return [];
    }
}
