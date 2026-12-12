<?php

namespace App\Ai\Capabilities\Integration;

use App\Ai\Capabilities\CapabilityScope;
use App\Ai\Tools\Concerns\AuthorizesErpTool;
use App\Services\Automation\AgentCompatibilityMatcher;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use Stringable;

/**
 * Lista os agentes da Central que já tratam o pedido (somente leitura), com o motivo e os fluxos que os usam.
 */
class FindCompatibleAgentsTool implements Tool
{
    use AuthorizesErpTool;

    public function __construct(
        private readonly CapabilityScope $scope,
        private readonly AgentCompatibilityMatcher $matcher,
    ) {}

    public function description(): Stringable|string
    {
        return 'Procura na Central de Agentes os agentes que já fazem o que foi pedido (até 5, do mais compatível ao menos), '
            .'com motivo, autonomia, se está ligado e os fluxos que o usam. Use SEMPRE antes de propor criar um agente novo: '
            .'reaproveitar vem primeiro.';
    }

    public function handle(Request $request): Stringable|string
    {
        if ($error = $this->checkPermission('automation.agents.view')) {
            return $error;
        }

        $candidates = $this->matcher->match(
            $this->scope,
            trim((string) $request->string('request')),
            trim((string) $request->string('probe_ref')) ?: null,
        );

        return $this->json([
            'candidates' => $candidates,
            'hint' => $candidates === []
                ? 'Nenhum agente existente trata isso: proponha criar um (mode=create).'
                : 'Prefira reaproveitar o primeiro candidato (mode=reuse) se ele cobre o pedido.',
        ]);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'request' => $schema->string()->description('O que o usuário quer delegar ou evitar, em poucas palavras')->required(),
            'probe_ref' => $schema->string()->description('probe_ref/check_ref da verificação de origem, quando houver'),
        ];
    }
}
