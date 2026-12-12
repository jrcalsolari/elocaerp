<?php

declare(strict_types=1);

namespace App\Services\Automation;

use App\Enums\AgentAutonomy;
use App\Models\Agent;
use App\Services\Automation\Agents\AgentInstructionClassifier;
use App\Support\Automation\AgentObserveDelivery;
use App\Support\Automation\AgentTriggerConfigNormalizer;
use App\Support\Automation\FlowGraphAgentUsage;
use App\Support\Automation\FlowGraphNormalizer;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class AgentManagementService
{
    public function __construct(
        private readonly AgentInstructionClassifier $instructionClassifier,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public function createCustom(array $data, ?string $userId): Agent
    {
        $intent = $this->instructionClassifier->classify((string) $data['instructions']);

        return DB::transaction(function () use ($data, $userId, $intent): Agent {
            $autonomy = AgentAutonomy::from($data['autonomy'] ?? AgentAutonomy::Fix->value);

            $agent = Agent::query()->create([
                'name' => $data['name'],
                'instructions' => $data['instructions'],
                'autonomy' => $autonomy,
                'observe_delivery' => AgentObserveDelivery::normalize(
                    is_array($data['observe_delivery'] ?? null) ? $data['observe_delivery'] : null,
                    $autonomy,
                ),
                'can_destructive' => (bool) ($data['can_destructive'] ?? false),
                'internet_access' => (bool) ($data['internet_access'] ?? $intent['internet_access']),
                'internet_access_reason' => $data['internet_access_reason'] ?? $intent['internet_reason'],
                'needs_connection' => (bool) ($data['needs_connection'] ?? $intent['needs_connection']),
                'needs_connection_reason' => $data['needs_connection_reason'] ?? $intent['connection_reason'],
                'enabled' => false,
                'created_by' => $userId,
            ]);

            return $agent;
        });
    }

    /**
     * @param  array<string, mixed>  $triggerConfig
     */
    public function syncTriggerConfig(Agent $agent, array $triggerConfig): Agent
    {
        $normalized = AgentTriggerConfigNormalizer::normalize($triggerConfig);
        $agent->automations()->first()?->update(['trigger_config' => $normalized]);

        return $agent->fresh(['automations']);
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    public function syncFlow(Agent $agent, array $payload): Agent
    {
        $automation = $agent->automations()->first();

        if ($automation === null) {
            return $agent;
        }

        $flowGraph = FlowGraphNormalizer::normalize($payload['flow_graph'] ?? []);
        $filterConfig = FlowGraphNormalizer::filterConfigFromGraph($flowGraph);

        $automation->update([
            'name' => $payload['name'] ?? $automation->name,
            'flow_graph' => $flowGraph,
            'filter_config' => $filterConfig !== [] ? $filterConfig : null,
        ]);

        return $agent->fresh(['automations']);
    }

    public function reclassifyInstructions(Agent $agent, string $instructions, ?bool $internetOverride, ?bool $connectionOverride): Agent
    {
        $intent = $this->instructionClassifier->classify($instructions);

        $agent->update([
            'instructions' => $instructions,
            'internet_access' => $internetOverride ?? $intent['internet_access'],
            'internet_access_reason' => $intent['internet_reason'],
            'needs_connection' => $connectionOverride ?? $intent['needs_connection'],
            'needs_connection_reason' => $intent['connection_reason'],
        ]);

        return $agent->fresh();
    }

    /**
     * @throws ValidationException
     */
    public function assertCanDelete(Agent $agent): void
    {
        if (filled($agent->catalog_key)) {
            throw ValidationException::withMessages([
                'agent' => 'Agentes do catálogo não podem ser excluídos. Desligue o cargo ou restaure o fluxo padrão.',
            ]);
        }

        if (FlowGraphAgentUsage::anyEnabledFlowUsingAgent($agent->id)) {
            throw ValidationException::withMessages([
                'agent' => 'Desligue todos os fluxos que usam este cargo antes de excluir.',
            ]);
        }

        if ($agent->runs()->where('status', 'running')->where('agent_id', $agent->id)->exists()) {
            throw ValidationException::withMessages([
                'agent' => 'Aguarde a execução em andamento terminar antes de excluir.',
            ]);
        }

        if (FlowGraphAgentUsage::flowsUsingAgent($agent->id) !== []) {
            throw ValidationException::withMessages([
                'agent' => 'Remova este cargo dos fluxos antes de excluir.',
            ]);
        }
    }

    public function delete(Agent $agent): void
    {
        $this->assertCanDelete($agent);

        DB::transaction(function () use ($agent): void {
            $agent->delete();
        });
    }

    public function resetFlow(Agent $agent): Agent
    {
        $automation = $agent->automations()->first();
        if ($automation === null) {
            return $agent;
        }

        $flowGraph = self::defaultFlowGraph();
        $normalized = FlowGraphNormalizer::normalize($flowGraph);

        $automation->update([
            'flow_graph' => $normalized,
            'filter_config' => FlowGraphNormalizer::filterConfigFromGraph($normalized),
        ]);

        return $agent->fresh(['automations']);
    }

    /**
     * @return array{nodes: list<array<string, mixed>>, edges: list<array<string, string>>}
     */
    public static function defaultFlowGraphWithoutAgent(): array
    {
        return [
            'nodes' => [
                ['id' => 'when-1', 'type' => 'when', 'label' => 'Gatilho', 'position' => ['x' => 200, 'y' => 48]],
                ['id' => 'if-1', 'type' => 'if', 'label' => 'Condição', 'position' => ['x' => 200, 'y' => 200], 'filter' => []],
                [
                    'id' => 'notify-1',
                    'type' => 'notify',
                    'label' => 'Aviso inicial',
                    'position' => ['x' => 200, 'y' => 352],
                    'notify' => ['audience' => 'team', 'message' => 'Configure as ações deste fluxo.'],
                ],
            ],
            'edges' => [
                ['from' => 'when-1', 'to' => 'if-1'],
                ['from' => 'if-1', 'to' => 'notify-1', 'branch' => 'yes'],
            ],
        ];
    }

    public static function defaultFlowGraph(?string $defaultAgentId = null): array
    {
        $agentNode = [
            'id' => 'agent-1',
            'type' => 'agent',
            'label' => 'Executar agente',
            'position' => ['x' => 200, 'y' => 352],
        ];

        if ($defaultAgentId !== null) {
            $agentNode['agent_id'] = $defaultAgentId;
        }

        return [
            'nodes' => [
                ['id' => 'when-1', 'type' => 'when', 'label' => 'Gatilho', 'position' => ['x' => 200, 'y' => 48]],
                ['id' => 'if-1', 'type' => 'if', 'label' => 'Condição', 'position' => ['x' => 200, 'y' => 200], 'filter' => ['missing_data' => true]],
                $agentNode,
            ],
            'edges' => [
                ['from' => 'when-1', 'to' => 'if-1'],
                ['from' => 'if-1', 'to' => 'agent-1'],
            ],
        ];
    }
}
