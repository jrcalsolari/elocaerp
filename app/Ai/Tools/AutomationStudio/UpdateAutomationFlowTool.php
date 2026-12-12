<?php

declare(strict_types=1);

namespace App\Ai\Tools\AutomationStudio;

use App\Ai\Support\AutomationStudioPayload;
use App\Ai\Tools\Concerns\AuthorizesErpTool;
use App\Models\AgentAutomation;
use App\Services\Automation\FlowManagementService;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Approvals\Approval;
use Laravel\Ai\Concerns\InteractsWithApprovals;
use Laravel\Ai\Contracts\Approvable;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use Stringable;

class UpdateAutomationFlowTool implements Approvable, Tool
{
    use AuthorizesErpTool;
    use InteractsWithApprovals;

    public function __construct(
        private readonly FlowManagementService $flows,
    ) {
        $this->requireApproval('Aguardando confirmação para alterar o fluxo.');
    }

    public function description(): Stringable|string
    {
        return 'Altera gatilho, nome ou interruptor de um fluxo existente. O gráfico de passos é preservado. '
            .'Passe só os campos que mudam. Confirme na interface.';
    }

    public function shouldRequestApproval(Request $request): ?Approval
    {
        if ($this->checkPermission('automation.flows.update') !== null || $this->problem($request) !== null) {
            return null;
        }

        return Approval::required('Confirme a alteração do fluxo.');
    }

    public function handle(Request $request): Stringable|string
    {
        if ($error = $this->checkPermission('automation.flows.update')) {
            return $error;
        }

        if ($problem = $this->problem($request)) {
            return $this->json(['error' => $problem]);
        }

        $flow = AgentAutomation::query()->findOrFail(trim((string) $request->string('flow_id')));
        $payload = [];

        $name = trim((string) $request->string('name'));
        if ($name !== '') {
            $payload['name'] = $name;
        }

        if ($request->has('enabled')) {
            $payload['enabled'] = $request->boolean('enabled');
        }

        if ($this->touchesTrigger($request)) {
            $trigger = AutomationStudioPayload::trigger($request->all());
            if (isset($trigger['error'])) {
                return $this->json(['error' => $trigger['error']]);
            }

            $payload['trigger_config'] = $trigger['config'];
        }

        $updated = $this->flows->update($flow, $payload);

        return $this->json([
            'success' => true,
            'flow_id' => $updated->id,
            'name' => $updated->name,
            'enabled' => (bool) $updated->enabled,
            'trigger' => $updated->trigger_config,
            'ui_actions' => [['type' => 'reload_list']],
        ]);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'flow_id' => $schema->string()->description('UUID do fluxo')->required(),
            'name' => $schema->string()->description('Novo nome, se for renomear'),
            'enabled' => $schema->boolean()->description('Ligar ou desligar o fluxo'),
            'daily_at' => $schema->string()->description('Novo horário diário HH:MM'),
            'poll_minutes' => $schema->integer()->description('Nova varredura em minutos'),
            'events' => $schema->array()->description('Novos eventos, substituem os atuais quando enviados'),
            'weekly_days' => $schema->array()->description('Dias da agenda semanal'),
            'weekly_time' => $schema->string()->description('Horário semanal HH:MM'),
            'cron' => $schema->string()->description('Nova expressão cron'),
        ];
    }

    private function problem(Request $request): ?string
    {
        $flow = AgentAutomation::query()->find(trim((string) $request->string('flow_id')));
        if (! $flow instanceof AgentAutomation) {
            return 'Fluxo não encontrado. Use o id de ListAutomationStudioTool.';
        }

        $name = trim((string) $request->string('name'));
        if ($name !== '' && (mb_strlen($name) < 3 || mb_strlen($name) > 120)) {
            return 'O nome do fluxo precisa ter entre 3 e 120 caracteres.';
        }

        if (! $this->touchesTrigger($request) && $name === '' && ! $request->has('enabled')) {
            return 'Informe o que muda: nome, enabled ou gatilho.';
        }

        if (! $this->touchesTrigger($request)) {
            return null;
        }

        $trigger = AutomationStudioPayload::trigger($request->all());

        return $trigger['error'] ?? null;
    }

    private function touchesTrigger(Request $request): bool
    {
        $data = $request->all();

        foreach (['daily_at', 'poll_minutes', 'events', 'weekly_days', 'weekly_time', 'cron'] as $key) {
            if (! array_key_exists($key, $data)) {
                continue;
            }

            $value = $data[$key];
            if ($value === null || $value === '' || $value === []) {
                continue;
            }

            return true;
        }

        return false;
    }
}
