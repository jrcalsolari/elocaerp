<?php

declare(strict_types=1);

namespace App\Services\Automation;

use App\Models\AgentAutomation;
use App\Support\Automation\AgentTriggerConfigNormalizer;
use App\Support\Automation\FlowGraphCycleDetector;
use App\Support\Automation\FlowGraphNormalizer;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class FlowManagementService
{
    /**
     * @param  array<string, mixed>  $data
     */
    public function create(array $data, ?string $userId): AgentAutomation
    {
        $triggerConfig = AgentTriggerConfigNormalizer::normalize($data['trigger_config'] ?? []);
        $flowGraph = FlowGraphNormalizer::normalize(
            $data['flow_graph'] ?? AgentManagementService::defaultFlowGraphWithoutAgent(),
            null,
        );

        $this->assertGraphValid($flowGraph, null);

        return DB::transaction(function () use ($data, $triggerConfig, $flowGraph): AgentAutomation {
            $filterConfig = FlowGraphNormalizer::filterConfigFromGraph($flowGraph);

            return AgentAutomation::query()->create([
                'agent_id' => $data['agent_id'] ?? null,
                'name' => $data['name'],
                'enabled' => (bool) ($data['enabled'] ?? false),
                'flow_graph' => $flowGraph,
                'trigger_config' => $triggerConfig,
                'filter_config' => $filterConfig !== [] ? $filterConfig : null,
            ]);
        });
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    public function update(AgentAutomation $flow, array $payload): AgentAutomation
    {
        $flowGraph = FlowGraphNormalizer::normalize(
            $payload['flow_graph'] ?? $flow->flow_graph ?? [],
            $flow->id,
        );

        $this->assertGraphValid($flowGraph, $flow->id);

        $filterConfig = FlowGraphNormalizer::filterConfigFromGraph($flowGraph);

        $triggerConfig = isset($payload['trigger_config'])
            ? AgentTriggerConfigNormalizer::normalize($payload['trigger_config'])
            : $flow->trigger_config;

        $flow->update([
            'name' => $payload['name'] ?? $flow->name,
            'enabled' => array_key_exists('enabled', $payload) ? (bool) $payload['enabled'] : $flow->enabled,
            'flow_graph' => $flowGraph,
            'trigger_config' => $triggerConfig,
            'filter_config' => $filterConfig !== [] ? $filterConfig : null,
            'agent_id' => array_key_exists('agent_id', $payload) ? $payload['agent_id'] : $flow->agent_id,
        ]);

        return $flow->fresh();
    }

    /**
     * Liga ou desliga um fluxo. Ao ligar, liga também o agente dele (fluxo ligado com agente desligado não roda).
     */
    public function setActive(AgentAutomation $flow, bool $active): AgentAutomation
    {
        if ($active) {
            $this->assertGraphValid(FlowGraphNormalizer::normalize($flow->flow_graph ?? [], $flow->id), $flow->id);
        }

        return DB::transaction(function () use ($flow, $active): AgentAutomation {
            $flow->forceFill(['enabled' => $active])->save();

            if ($active && $flow->agent !== null && ! $flow->agent->enabled) {
                $flow->agent->forceFill(['enabled' => true])->save();
            }

            return $flow->fresh('agent');
        });
    }

    public function resetToDefault(AgentAutomation $flow): AgentAutomation
    {
        $graph = FlowGraphNormalizer::normalize(AgentManagementService::defaultFlowGraph(), $flow->id);

        $flow->update([
            'flow_graph' => $graph,
            'filter_config' => FlowGraphNormalizer::filterConfigFromGraph($graph),
        ]);

        return $flow->fresh();
    }

    public function delete(AgentAutomation $flow): void
    {
        if ($flow->enabled) {
            throw ValidationException::withMessages([
                'flow' => 'Desligue o fluxo antes de excluir.',
            ]);
        }

        if ($flow->runs()->where('status', 'running')->exists()) {
            throw ValidationException::withMessages([
                'flow' => 'Aguarde execuções em andamento.',
            ]);
        }

        $flow->delete();
    }

    /**
     * @param  array<string, mixed>  $flowGraph
     */
    private function assertGraphValid(array $flowGraph, ?string $flowId): void
    {
        $errors = FlowGraphCycleDetector::detect($flowGraph, $flowId);
        if ($errors !== []) {
            throw ValidationException::withMessages([
                'flow_graph' => $errors[0],
            ]);
        }
    }
}
