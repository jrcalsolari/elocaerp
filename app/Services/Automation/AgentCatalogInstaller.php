<?php

declare(strict_types=1);

namespace App\Services\Automation;

use App\Automation\Catalog\DefaultAgentInstructions;
use App\Automation\Catalog\DefaultAgentsCatalog;
use App\Enums\AgentAutonomy;
use App\Models\Agent;
use App\Models\AgentAutomation;
use App\Services\Automation\Agents\AgentInstructionClassifier;
use App\Support\Automation\AgentObserveDelivery;

final class AgentCatalogInstaller
{
    public function __construct(
        private readonly AgentInstructionClassifier $instructionClassifier,
    ) {}

    public function installMissing(): int
    {
        $this->repairCatalogAutomationAgentNodes();

        $created = 0;

        foreach (DefaultAgentsCatalog::agentsForCompany() as $catalogKey => $definition) {
            $agent = Agent::query()->where('catalog_key', $catalogKey)->first();

            if ($agent !== null) {
                continue;
            }

            $intent = $this->instructionClassifier->classify($definition['instructions']);
            $autonomy = AgentAutonomy::from($definition['autonomy']);

            $agent = Agent::query()->create([
                'catalog_key' => $catalogKey,
                'catalog_module' => $definition['module'] ?? null,
                'name' => $definition['name'],
                'instructions' => $definition['instructions'],
                'autonomy' => $autonomy,
                'observe_delivery' => AgentObserveDelivery::normalize(
                    is_array($definition['observe_delivery'] ?? null) ? $definition['observe_delivery'] : null,
                    $autonomy,
                ),
                'enabled' => false,
                'internet_access' => $intent['internet_access'],
                'internet_access_reason' => $intent['internet_reason'],
                'needs_connection' => $intent['needs_connection'],
                'needs_connection_reason' => $intent['connection_reason'],
            ]);

            $automation = $definition['automation'];

            $flowGraph = $automation['flow_graph'];
            foreach ($flowGraph['nodes'] ?? [] as $index => $node) {
                if (($node['type'] ?? '') === 'agent' && empty($node['agent_id'])) {
                    $flowGraph['nodes'][$index]['agent_id'] = $agent->id;
                }
            }

            AgentAutomation::query()->create([
                'agent_id' => $agent->id,
                'name' => $automation['name'],
                'enabled' => false,
                'flow_graph' => $flowGraph,
                'trigger_config' => $automation['trigger_config'],
                'filter_config' => $automation['filter_config'],
            ]);

            $created++;
        }

        return $created;
    }

    /**
     * Garante que blocos "Executar agente" apontem para o cargo dono do fluxo.
     */
    public function repairCatalogAutomationAgentNodes(): int
    {
        $repaired = 0;

        AgentAutomation::query()
            ->whereNotNull('agent_id')
            ->whereHas('agent', fn ($query) => $query->whereNotNull('catalog_key'))
            ->each(function (AgentAutomation $automation) use (&$repaired): void {
                $graph = is_array($automation->flow_graph) ? $automation->flow_graph : null;
                if ($graph === null) {
                    return;
                }

                $changed = false;
                foreach ($graph['nodes'] ?? [] as $index => $node) {
                    if (($node['type'] ?? '') !== 'agent') {
                        continue;
                    }

                    if (filled($node['agent_id'] ?? null)) {
                        continue;
                    }

                    $graph['nodes'][$index]['agent_id'] = (string) $automation->agent_id;
                    $changed = true;
                }

                if (! $changed) {
                    return;
                }

                $automation->update(['flow_graph' => $graph]);
                $repaired++;
            });

        return $repaired;
    }

    /**
     * Sobrescreve a missão dos agentes de catálogo já instalados com o texto vigente do repositório.
     */
    public function syncCatalogInstructions(): int
    {
        $updated = 0;

        foreach (array_keys(DefaultAgentsCatalog::agents()) as $catalogKey) {
            $agent = Agent::query()->where('catalog_key', $catalogKey)->first();

            if ($agent === null) {
                continue;
            }

            $definition = DefaultAgentsCatalog::agents()[$catalogKey] ?? null;
            if ($definition === null) {
                continue;
            }

            $instructions = DefaultAgentInstructions::for($catalogKey);
            $payload = [
                'instructions' => $instructions,
                'catalog_module' => $definition['module'] ?? null,
            ];

            $observe = AgentObserveDelivery::normalize(
                is_array($definition['observe_delivery'] ?? null) ? $definition['observe_delivery'] : null,
                $agent->autonomy ?? AgentAutonomy::Fix,
            );
            if ($observe !== $agent->observe_delivery) {
                $payload['observe_delivery'] = $observe;
            }

            if (
                $agent->instructions === $instructions
                && $agent->catalog_module === ($definition['module'] ?? null)
                && ! array_key_exists('observe_delivery', $payload)
            ) {
                continue;
            }

            $agent->update($payload);
            $updated++;
        }

        return $updated;
    }
}
