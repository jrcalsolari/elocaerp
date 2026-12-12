<?php

declare(strict_types=1);

namespace App\Ai\Tools\AutomationStudio;

use App\Ai\Support\AutomationStudioPayload;
use App\Ai\Tools\Concerns\AuthorizesErpTool;
use App\Services\Automation\FlowManagementService;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Approvals\Approval;
use Laravel\Ai\Concerns\InteractsWithApprovals;
use Laravel\Ai\Contracts\Approvable;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use Stringable;

class CreateAutomationFlowTool implements Approvable, Tool
{
    use AuthorizesErpTool;
    use InteractsWithApprovals;

    public function __construct(
        private readonly FlowManagementService $flows,
    ) {
        $this->requireApproval('Aguardando confirmação para criar o fluxo.');
    }

    public function description(): Stringable|string
    {
        return 'Cria um fluxo para um cargo existente. O gatilho usa só o que foi pedido (horário, varredura, evento, semanal ou cron). '
            .'Nasce desligado, salvo enabled=true quando o usuário pediu para ligar.';
    }

    public function shouldRequestApproval(Request $request): ?Approval
    {
        if ($this->checkPermission('automation.flows.create') !== null || $this->problem($request) !== null) {
            return null;
        }

        return Approval::required('Confirme a criação do fluxo.');
    }

    public function handle(Request $request): Stringable|string
    {
        if ($error = $this->checkPermission('automation.flows.create')) {
            return $error;
        }

        if ($problem = $this->problem($request)) {
            return $this->json(['error' => $problem]);
        }

        $agent = AutomationStudioPayload::agent(trim((string) $request->string('agent_id')));
        if (is_string($agent)) {
            return $this->json(['error' => $agent]);
        }

        $trigger = AutomationStudioPayload::trigger($request->all());
        if (isset($trigger['error'])) {
            return $this->json(['error' => $trigger['error']]);
        }

        $enabled = $request->boolean('enabled');

        $flow = $this->flows->create([
            'name' => trim((string) $request->string('name')),
            'agent_id' => $agent->id,
            'enabled' => $enabled,
            'trigger_config' => $trigger['config'],
            'flow_graph' => AutomationStudioPayload::flowGraph($agent->id),
        ], $this->user()->id);

        return $this->json([
            'success' => true,
            'flow_id' => $flow->id,
            'name' => $flow->name,
            'agent_id' => $flow->agent_id,
            'enabled' => (bool) $flow->enabled,
            'trigger' => $flow->trigger_config,
            'message' => "Fluxo {$flow->name} criado (".AutomationStudioPayload::describeTrigger($request->all()).', '.($flow->enabled ? 'ligado' : 'desligado').').',
            'ui_actions' => [['type' => 'reload_list']],
        ]);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'name' => $schema->string()->description('Nome do fluxo')->required(),
            'agent_id' => $schema->string()->description('UUID do cargo que executa o fluxo')->required(),
            'daily_at' => $schema->string()->description('Horário diário HH:MM, se o pedido for todo dia'),
            'poll_minutes' => $schema->integer()->description('Intervalo da varredura, se pedida'),
            'events' => $schema->array()->description('Chaves de evento do catálogo'),
            'weekly_days' => $schema->array()->description('Dias 1 a 7 da agenda semanal'),
            'weekly_time' => $schema->string()->description('Horário HH:MM da agenda semanal'),
            'cron' => $schema->string()->description('Cron de 5 campos, só se pedido'),
            'enabled' => $schema->boolean()->description('true somente se o usuário pediu para ligar agora'),
        ];
    }

    private function problem(Request $request): ?string
    {
        $name = trim((string) $request->string('name'));
        if (mb_strlen($name) < 3 || mb_strlen($name) > 120) {
            return 'O nome do fluxo precisa ter entre 3 e 120 caracteres.';
        }

        $agent = AutomationStudioPayload::agent(trim((string) $request->string('agent_id')));
        if (is_string($agent)) {
            return $agent;
        }

        $trigger = AutomationStudioPayload::trigger($request->all());

        return $trigger['error'] ?? null;
    }
}
