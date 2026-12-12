<?php

declare(strict_types=1);

namespace App\Ai\Tools\AutomationStudio;

use App\Ai\Support\AutomationStudioPayload;
use App\Ai\Tools\Concerns\AuthorizesErpTool;
use App\Enums\AgentAutonomy;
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

class CreateAutomationAgentTool implements Approvable, Tool
{
    use AuthorizesErpTool;
    use InteractsWithApprovals;

    public function __construct(
        private readonly AgentManagementService $agents,
        private readonly ?FlowManagementService $flows = null,
    ) {
        $this->requireApproval('Aguardando confirmação para criar o cargo.');
    }

    public function description(): Stringable|string
    {
        return 'Cria um cargo personalizado de automação. Se o pedido já disser quando rodar (horário, varredura, evento, semanal ou cron), '
            .'passe o gatilho aqui: cargo e fluxo nascem juntos numa só confirmação. Sem gatilho, cria só o cargo. '
            .'Confirme na interface antes de gravar. Não use para cargo de catálogo.';
    }

    public function shouldRequestApproval(Request $request): ?Approval
    {
        if ($this->checkPermission('automation.agents.create') !== null || $this->problem($request) !== null) {
            return null;
        }

        return Approval::required('Confirme a criação do cargo de automação.');
    }

    public function handle(Request $request): Stringable|string
    {
        if ($error = $this->checkPermission('automation.agents.create')) {
            return $error;
        }

        if ($problem = $this->problem($request)) {
            return $this->json(['error' => $problem]);
        }

        $autonomy = AutomationStudioPayload::autonomy($request->string('autonomy'));
        if (! $autonomy instanceof AgentAutonomy) {
            return $this->json(['error' => $autonomy]);
        }

        $withFlow = AutomationStudioPayload::hasTrigger($request->all());
        $trigger = $withFlow ? AutomationStudioPayload::trigger($request->all()) : null;

        [$agent, $flow] = DB::transaction(function () use ($request, $autonomy, $withFlow, $trigger): array {
            $agent = $this->agents->createCustom([
                'name' => trim((string) $request->string('name')),
                'instructions' => trim((string) $request->string('instructions')),
                'autonomy' => $autonomy->value,
                'can_destructive' => $request->boolean('can_destructive'),
            ], $this->user()->id);

            if (! $withFlow) {
                return [$agent, null];
            }

            $flowName = trim((string) $request->string('flow_name'));

            $flow = ($this->flows ?? app(FlowManagementService::class))->create([
                'name' => $flowName !== '' ? $flowName : $agent->name,
                'agent_id' => $agent->id,
                'enabled' => $request->boolean('enabled'),
                'trigger_config' => $trigger['config'],
                'flow_graph' => AutomationStudioPayload::flowGraph($agent->id),
            ], $this->user()->id);

            return [$agent, $flow];
        });

        $message = $flow === null
            ? "Cargo {$agent->name} criado. Falta o fluxo que diz quando ele trabalha."
            : "Cargo {$agent->name} criado, com o fluxo {$flow->name} ("
                .AutomationStudioPayload::describeTrigger($request->all()).', '.($flow->enabled ? 'ligado' : 'desligado').').';

        return $this->json(array_filter([
            'success' => true,
            'agent_id' => $agent->id,
            'name' => $agent->name,
            'autonomy' => $agent->autonomy?->value,
            'enabled' => false,
            'flow_id' => $flow?->id,
            'flow_enabled' => $flow !== null ? (bool) $flow->enabled : null,
            'message' => $message,
            'next' => $flow === null ? 'Se o usuário disse quando rodar, crie o fluxo com CreateAutomationFlowTool usando este agent_id.' : null,
            'ui_actions' => [['type' => 'reload_list']],
        ], static fn (mixed $value): bool => $value !== null));
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'name' => $schema->string()->description('Nome curto do cargo')->required(),
            'instructions' => $schema->string()->description('Missão operacional: o que fazer, de onde copiar dados e o que é proibido')->required(),
            'autonomy' => $schema->string()->description('observe, fix ou full_work')->required(),
            'can_destructive' => $schema->boolean()->description('true só se o usuário pediu exclusão, cancelamento ou estorno'),
            'flow_name' => $schema->string()->description('Nome do fluxo, quando o gatilho vier junto'),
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
        $instructions = trim((string) $request->string('instructions'));

        if (mb_strlen($name) < 3 || mb_strlen($name) > 120) {
            return 'O nome do cargo precisa ter entre 3 e 120 caracteres.';
        }

        if (mb_strlen($instructions) < 40 || mb_strlen($instructions) > 16000) {
            return 'As instruções precisam descrever a missão com pelo menos 40 caracteres.';
        }

        $autonomy = AutomationStudioPayload::autonomy($request->string('autonomy'));
        if (is_string($autonomy)) {
            return $autonomy;
        }

        if (AutomationStudioPayload::hasTrigger($request->all())) {
            return AutomationStudioPayload::trigger($request->all())['error'] ?? null;
        }

        return null;
    }
}
