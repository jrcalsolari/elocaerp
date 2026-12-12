<?php

namespace App\Ai\Capabilities\Integration;

use App\Ai\Tools\Concerns\AuthorizesErpTool;
use App\Models\Agent;
use App\Models\AgentAutomation;
use App\Models\User;
use App\Services\Automation\AgentIntervalTickService;
use App\Services\Automation\AgentManagementService;
use App\Services\Automation\FlowManagementService;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Facades\DB;
use Laravel\Ai\Approvals\Approval;
use Laravel\Ai\Concerns\InteractsWithApprovals;
use Laravel\Ai\Contracts\Approvable;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use Stringable;
use Throwable;

/**
 * Aplica, depois da confirmação do usuário, a proposta de agente: cria (ou reaproveita) o agente e o fluxo,
 * sempre desligados. Execução única roda uma vez agora; recorrente fica desligado até alguém ligar na Central.
 * O agente criado roda como quem delegou (permission_role_id + created_by), nunca com mais permissões.
 */
class ApplyAgentProposalTool implements Approvable, Tool
{
    use AuthorizesErpTool;
    use InteractsWithApprovals;

    public function __construct(
        private readonly AgentManagementService $agents,
        private readonly FlowManagementService $flows,
        private readonly AgentIntervalTickService $tick,
    ) {
        $this->requireApproval('Aguardando confirmação para criar o agente na Central.');
    }

    public function description(): Stringable|string
    {
        return 'Aplica a proposta de agente (o mesmo JSON do bloco agent_proposal) depois da confirmação do usuário: '
            .'cria ou reaproveita o agente e cria o fluxo DESLIGADO; execução única (once) roda uma vez agora. '
            .'Só chame depois de mostrar o bloco agent_proposal.';
    }

    public function shouldRequestApproval(Request $request): ?Approval
    {
        $proposal = $this->proposal($request);

        if (is_string($proposal) || $this->missingPermission($proposal) !== null) {
            return null;
        }

        $what = $proposal['mode'] === 'create'
            ? "Criar o agente \"{$proposal['agent']['name']}\" e o fluxo \"{$proposal['flow']['name']}\""
            : "Criar o fluxo \"{$proposal['flow']['name']}\" para o agente \"{$proposal['agent']['name']}\"";
        $how = $proposal['flow']['kind'] === 'once'
            ? 'e executar uma vez agora.'
            : 'desligado (você liga na Central quando quiser).';

        return Approval::required("{$what} {$how}");
    }

    public function handle(Request $request): Stringable|string
    {
        $proposal = $this->proposal($request);

        if (is_string($proposal)) {
            return $this->json(['error' => $proposal]);
        }

        if ($error = $this->missingPermission($proposal)) {
            return $error;
        }

        $user = $this->user();
        $roleId = $user->tenantMember()?->roles()->value('roles.id');

        if ($proposal['mode'] === 'create' && $roleId === null && ! $user->is_master) {
            return $this->json(['error' => 'Seu usuário não tem um perfil de permissão; peça a um administrador para criar o agente na Central.']);
        }

        try {
            [$agent, $flow] = DB::transaction(function () use ($proposal, $user, $roleId): array {
                $agent = $proposal['mode'] === 'create'
                    ? $this->createAgent($proposal['agent'], $user, $roleId)
                    : Agent::query()->findOrFail($proposal['agent']['id']);

                $flow = $this->flows->create([
                    'name' => $proposal['flow']['name'],
                    'agent_id' => $agent->id,
                    'enabled' => false,
                    'trigger_config' => $proposal['flow']['trigger_config'],
                    'flow_graph' => self::graph((string) $agent->id),
                ], $user->id);

                return [$agent, $flow];
            });
        } catch (Throwable $exception) {
            report($exception);

            return $this->json(['error' => 'Não consegui criar o agente na Central agora. Nada foi gravado.']);
        }

        $ranOnce = false;

        if ($proposal['flow']['kind'] === 'once') {
            $this->tick->runNow($flow);
            $ranOnce = true;
        }

        $run = $ranOnce ? $agent->runs()->latest('created_at')->first() : null;

        return $this->json([
            'success' => true,
            'agent_id' => (string) $agent->id,
            'flow_id' => (string) $flow->id,
            'ran_once' => $ranOnce,
            'run_status' => $run?->status,
            'message' => $this->resultMessage($proposal, $agent, $flow, $ranOnce, $run?->summary),
            // Cartão montado pelo sistema após a confirmação: permite ligar o que nasceu desligado.
            'result_blocks' => [[
                'type' => 'agent_created',
                'agent_id' => (string) $agent->id,
                'agent_name' => (string) $agent->name,
                'flow_id' => (string) $flow->id,
                'flow_name' => (string) $flow->name,
                'kind' => $proposal['flow']['kind'],
                'enabled' => (bool) $flow->fresh()->enabled && (bool) $agent->fresh()->enabled,
                'ran_once' => $ranOnce,
                'can_toggle' => (bool) auth()->user()?->can('automation.flows.toggle'),
            ]],
        ]);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'proposal' => $schema->string()
                ->description('JSON da proposta: {"mode":"reuse|create","agent_id"?,"agent"?:{"name","instructions","autonomy","internet_access"},"flow":{"kind":"once|recurring","name","trigger"?},"classification","summary","approval_actions":[],"limitations":[],"source"?:{"probe_ref","title"}}')
                ->required(),
        ];
    }

    /**
     * @return array<string, mixed>|string
     */
    private function proposal(Request $request): array|string
    {
        $decoded = json_decode((string) $request->string('proposal'), true);

        return is_array($decoded) ? AgentProposal::normalize($decoded) : 'proposal precisa ser um JSON válido.';
    }

    /**
     * @param  array<string, mixed>  $proposal
     */
    private function missingPermission(array $proposal): ?string
    {
        $permissions = ['automation.flows.create'];

        if ($proposal['mode'] === 'create') {
            $permissions[] = 'automation.agents.create';
        }

        if ($proposal['flow']['kind'] === 'once') {
            $permissions[] = 'automation.flows.update';
        }

        foreach ($permissions as $permission) {
            if ($error = $this->checkPermission($permission)) {
                return $error;
            }
        }

        return null;
    }

    /**
     * @param  array<string, mixed>  $agent
     */
    private function createAgent(array $agent, User $user, ?string $roleId): Agent
    {
        $created = $this->agents->createCustom([
            'name' => $agent['name'],
            'instructions' => $agent['instructions'],
            'autonomy' => $agent['autonomy'],
            'internet_access' => $agent['internet_access'],
        ], $user->id);

        // Marca de delegação: o executor passa a rodar como quem delegou (master sem perfil já roda com tudo).
        if ($roleId !== null) {
            $created->update(['permission_role_id' => $roleId]);
        }

        return $created;
    }

    /**
     * @param  array<string, mixed>  $proposal
     */
    private function resultMessage(array $proposal, Agent $agent, AgentAutomation $flow, bool $ranOnce, ?string $summary): string
    {
        $base = $proposal['mode'] === 'create'
            ? "Agente \"{$agent->name}\" e fluxo \"{$flow->name}\" criados na Central, desligados."
            : "Fluxo \"{$flow->name}\" criado para o agente \"{$agent->name}\", desligado.";

        if ($ranOnce) {
            return $base.' Executei uma vez agora'.($summary ? ': '.mb_substr($summary, 0, 300) : '.').' O registro fica na Auditoria da Central.';
        }

        return $base.' Para valer, ligue o fluxo na Central de Agentes.';
    }

    /**
     * @return array{nodes: list<array<string, mixed>>, edges: list<array<string, mixed>>}
     */
    private static function graph(string $agentId): array
    {
        return [
            'nodes' => [
                ['id' => 'when-1', 'type' => 'when', 'label' => 'Gatilho', 'position' => ['x' => 200, 'y' => 48]],
                ['id' => 'if-1', 'type' => 'if', 'label' => 'Condição', 'position' => ['x' => 200, 'y' => 200], 'filter' => []],
                ['id' => 'agent-1', 'type' => 'agent', 'label' => 'Executar agente', 'position' => ['x' => 200, 'y' => 352], 'agent_id' => $agentId],
            ],
            'edges' => [
                ['from' => 'when-1', 'to' => 'if-1'],
                ['from' => 'if-1', 'to' => 'agent-1', 'branch' => 'yes'],
            ],
        ];
    }
}
