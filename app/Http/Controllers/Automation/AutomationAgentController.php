<?php

namespace App\Http\Controllers\Automation;

use App\Automation\Catalog\AgentCatalogModules;
use App\Automation\Catalog\DefaultAgentsCatalog;
use App\Enums\AgentAutonomy;
use App\Http\Controllers\Controller;
use App\Http\Requests\Automation\StoreAgentRequest;
use App\Http\Requests\Automation\UpdateAgentFlowRequest;
use App\Http\Requests\Automation\UpdateAgentRequest;
use App\Models\Agent;
use App\Models\AgentAutomation;
use App\Models\AgentRun;
use App\Models\AutomationConnection;
use App\Models\AutomationFilterShortcut;
use App\Services\Automation\AgentManagementService;
use App\Support\Automation\AgentDiaryPresenter;
use App\Support\Automation\AutomationAuditQuery;
use App\Support\Automation\AutomationFilterScopeRegistry;
use App\Support\Automation\AutomationRunSerializer;
use App\Support\Automation\AutomationTriggerEventCatalog;
use App\Support\Automation\FlowGraphAgentUsage;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class AutomationAgentController extends Controller
{
    public function __construct(
        private readonly AgentManagementService $management,
    ) {}

    public function index(Request $request): Response
    {
        $flowUsageByAgent = FlowGraphAgentUsage::indexByAgent();

        $agentModels = Agent::query()
            ->with(['automations', 'runs' => fn ($q) => $q->latest()->limit(3)])
            ->orderBy('name')
            ->get()
            ->filter(fn (Agent $agent) => $this->isVisibleForCompanyModules($agent))
            ->values();
        $visibleAgentIds = $agentModels->pluck('id')->flip();

        $agents = $agentModels
            ->map(function (Agent $agent) use ($flowUsageByAgent) {
                $flowsUsing = $flowUsageByAgent[$agent->id] ?? [];

                return [
                    'id' => $agent->id,
                    'catalog_key' => $agent->catalog_key,
                    'catalog_module' => $agent->catalog_module
                        ?? ($agent->catalog_key ? DefaultAgentsCatalog::moduleKey($agent->catalog_key) : null),
                    'is_custom' => $agent->catalog_key === null,
                    'name' => $agent->name,
                    'instructions' => $agent->instructions,
                    'autonomy' => $agent->autonomy?->value,
                    'autonomy_label' => $agent->autonomy?->label(),
                    'observe_delivery' => $agent->observe_delivery,
                    'enabled' => $agent->enabled,
                    'paused_by_failures' => $agent->paused_by_failures,
                    'internet_access' => $agent->internet_access,
                    'internet_access_reason' => $agent->internet_access_reason,
                    'needs_connection' => $agent->needs_connection,
                    'needs_connection_reason' => $agent->needs_connection_reason,
                    'can_destructive' => $agent->can_destructive,
                    'flows_using' => $flowsUsing,
                    'flow_usage_count' => count($flowsUsing),
                    'automation' => $agent->automations->first() ? [
                        'id' => $agent->automations->first()->id,
                        'name' => $agent->automations->first()->name,
                        'enabled' => $agent->automations->first()->enabled,
                        'trigger_config' => $agent->automations->first()->trigger_config,
                        'filter_config' => $agent->automations->first()->filter_config,
                        'flow_graph' => $agent->automations->first()->flow_graph,
                    ] : null,
                    'recent_runs' => $agent->runs->map(fn (AgentRun $run) => [
                        'id' => $run->id,
                        'summary' => $run->summary,
                        'status' => $run->status,
                        'status_label' => AutomationRunSerializer::statusLabel((string) $run->status),
                        'created_at' => $run->created_at?->toIso8601String(),
                    ]),
                ];
            });

        $connections = AutomationConnection::query()
            ->with('actions.fieldMaps')
            ->orderBy('name')
            ->get()
            ->map(fn (AutomationConnection $connection) => [
                'id' => $connection->id,
                'name' => $connection->name,
                'base_url' => $connection->base_url,
                'enabled' => $connection->enabled,
                'actions' => $connection->actions->map(fn ($action) => [
                    'id' => $action->id,
                    'name' => $action->name,
                    'http_method' => $action->http_method,
                    'path' => $action->path,
                    'field_maps' => $action->fieldMaps,
                ]),
            ]);

        $flows = AgentAutomation::query()
            ->orderBy('name')
            ->get()
            ->filter(fn (AgentAutomation $flow) => $flow->agent_id === null || $visibleAgentIds->has($flow->agent_id))
            ->values()
            ->map(fn (AgentAutomation $flow) => [
                'id' => $flow->id,
                'name' => $flow->name,
                'enabled' => $flow->enabled,
                'agent_id' => $flow->agent_id,
                'trigger_config' => $flow->trigger_config,
                'filter_config' => $flow->filter_config,
                'flow_graph' => $flow->flow_graph,
            ]);

        $filterShortcuts = AutomationFilterShortcut::query()
            ->orderBy('name')
            ->get()
            ->map(fn (AutomationFilterShortcut $shortcut) => [
                'id' => $shortcut->id,
                'name' => $shortcut->name,
                'description' => $shortcut->description,
                'scope' => $shortcut->scope,
                'kind' => $shortcut->kind,
                'tql' => $shortcut->tql,
                'filter' => $shortcut->filter,
                'preset_match' => $shortcut->preset_match,
            ]);

        $agentDiary = AgentDiaryPresenter::forAgentId($request->string('diary_agent')->toString() ?: null);
        $automationAudit = AutomationAuditQuery::fromRequest($request);

        return Inertia::render('Automation/Agents/Index', [
            'agents' => $agents,
            'agentCatalogModules' => AgentCatalogModules::forFrontend(
                $agents->pluck('catalog_module')->filter()->unique()->values()->all(),
            ),
            'agentDiary' => $agentDiary,
            'automationAudit' => $automationAudit,
            'flows' => $flows,
            'connections' => $connections,
            'filterShortcuts' => $filterShortcuts,
            'autonomyOptions' => collect(AgentAutonomy::cases())->map(fn (AgentAutonomy $a) => [
                'value' => $a->value,
                'label' => $a->label(),
            ]),
            'filterScopeOptions' => AutomationFilterScopeRegistry::options(),
            'flowConditionSchema' => AutomationFilterScopeRegistry::flowConditionSchemas(),
            'triggerEventGroups' => AutomationTriggerEventCatalog::groupsForCompany(),
            'triggerEventLabels' => AutomationTriggerEventCatalog::labels(),
            'automationWorkspace' => [
                'syncManualRuns' => (bool) config('automation.sync_manual_runs', true),
            ],
        ]);
    }

    /**
     * Cargos de catálogo de módulos não contratados ficam ocultos, a menos que já estejam ligados.
     */
    private function isVisibleForCompanyModules(Agent $agent): bool
    {
        if ($agent->catalog_key === null || $agent->enabled) {
            return true;
        }

        if (! array_key_exists($agent->catalog_key, DefaultAgentsCatalog::agents())) {
            return true;
        }

        return DefaultAgentsCatalog::isAvailableForCompany($agent->catalog_key);
    }

    public function store(StoreAgentRequest $request): RedirectResponse
    {
        $agent = $this->management->createCustom(
            $request->validated(),
            $request->user()?->id,
        );

        return redirect()->route('automation.agents.index')
            ->with('success', 'Agente criado. Vincule-o a um fluxo na aba Fluxos.')
            ->with('automation_agents_tab', 'agents');
    }

    public function update(UpdateAgentRequest $request, Agent $agent): RedirectResponse
    {
        $data = $request->validated();

        if (isset($data['instructions'])) {
            $this->management->reclassifyInstructions(
                $agent,
                $data['instructions'],
                isset($data['internet_access']) ? (bool) $data['internet_access'] : null,
                isset($data['needs_connection']) ? (bool) $data['needs_connection'] : null,
            );
            unset($data['instructions'], $data['internet_access'], $data['needs_connection']);
        }

        $agent->update($data);

        return back()->with('success', 'Agente atualizado.');
    }

    public function updateFlow(UpdateAgentFlowRequest $request, Agent $agent): RedirectResponse
    {
        $this->management->syncFlow($agent, $request->validated());

        return back()->with('success', 'Fluxo salvo.');
    }

    public function resetFlow(Agent $agent): RedirectResponse
    {
        $this->management->resetFlow($agent);

        $flowId = $agent->automations()->value('id');

        return back()
            ->with('success', 'Fluxo restaurado para o modelo padrão.')
            ->with('automation_agents_tab', 'flows')
            ->with('automation_flow_id', $flowId)
            ->with('automation_flow_agent_id', $agent->id);
    }

    public function destroy(Agent $agent): RedirectResponse
    {
        try {
            $this->management->delete($agent);
        } catch (ValidationException $exception) {
            return back()->withErrors($exception->errors());
        }

        return redirect()
            ->route('automation.agents.index')
            ->with('success', 'Agente excluído.')
            ->with('automation_agents_tab', 'agents');
    }

    public function diary(Agent $agent): RedirectResponse
    {
        return redirect()->route('automation.agents.index', [
            'diary_agent' => $agent->id,
        ]);
    }
}
