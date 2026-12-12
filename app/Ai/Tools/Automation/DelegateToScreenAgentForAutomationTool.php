<?php

declare(strict_types=1);

namespace App\Ai\Tools\Automation;

use App\Ai\Support\ScreenAgentRegistry;
use App\Ai\Support\ScreenAgentRunner;
use App\Ai\Tools\Concerns\AuthorizesErpTool;
use App\Models\AiConversation;
use App\Models\User;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use Stringable;

class DelegateToScreenAgentForAutomationTool implements Tool
{
    use AuthorizesErpTool;

    public function __construct(
        private readonly ScreenAgentRegistry $registry,
        private readonly ScreenAgentRunner $runner,
        private readonly User $user,
        private readonly ?string $agentRunId = null,
    ) {}

    public function description(): Stringable|string
    {
        return 'Delega a um agente especializado de tela do ERP (mesmo copilot das listagens). '
            .'Use quando a autonomia permitir alteração (Corrigir / Fazer o trabalho inteiro). '
            .'Passe agent (ex.: partners, financial-titles-receivable, products, activation) e task com contexto completo. '
            .'Agent activation = Implanter Agent (somente diagnóstico de implantação NF-e; params.activation_project_id). '
            .'Mutações podem retornar pending_confirmation — nesse caso descreva o que falta aprovar; não invente sucesso.';
    }

    public function handle(Request $request): Stringable|string
    {
        if ($error = $this->checkPermission('ai.use')) {
            return $error;
        }

        $agentKey = trim((string) $request->string('agent'));
        if ($agentKey === '') {
            return $this->json(['error' => 'Informe o agente (ex.: partners).']);
        }

        try {
            $this->registry->getForCompany($agentKey);
        } catch (\InvalidArgumentException) {
            return $this->json([
                'error' => "Agente '{$agentKey}' não encontrado.",
                'available_agents' => collect($this->registry->catalog())->pluck('key')->all(),
            ]);
        }

        $task = trim((string) $request->string('task'));
        if ($task === '') {
            return $this->json(['error' => 'Informe a tarefa completa.']);
        }

        $params = $request->array('params');
        $params = is_array($params) ? $params : [];

        $conversation = $this->conversationForRun();
        $definition = $this->registry->getForCompany($agentKey);
        $context = $definition->buildContext($params, is_array($conversation->context) ? $conversation->context : []);

        try {
            $response = $this->runner->run($agentKey, $this->user, $conversation, $task, $params, []);
        } catch (\Throwable $exception) {
            report($exception);

            return $this->json(['agent' => $agentKey, 'error' => 'O agente da tela falhou ao executar a tarefa: '.$exception->getMessage()]);
        }
        $this->runner->persistResult($conversation, $response, $context, $agentKey);
        $pending = $response->hasPendingApprovals() ? $conversation->fresh()->pending_approvals : null;

        return $this->json([
            'answer' => trim((string) $response->text),
            'pending_confirmation' => $pending !== null && $pending !== [],
            'pending' => $pending,
            'conversation_id' => $conversation->id,
        ]);
    }

    /**
     * Uma conversa por execução da automação: delegações seguidas compartilham contexto e as
     * aprovações pendentes ficam guardadas para o usuário confirmar no histórico do assistente.
     */
    private function conversationForRun(): AiConversation
    {
        if ($this->agentRunId !== null) {
            $existing = AiConversation::query()
                ->where('user_id', $this->user->id)
                ->where('context->agent_run_id', $this->agentRunId)
                ->latest()
                ->first();

            if ($existing !== null) {
                return $existing;
            }
        }

        return AiConversation::query()->create([
            'user_id' => $this->user->id,
            'title' => 'Automação',
            'status' => 'active',
            'context' => array_filter([
                'source' => 'automation',
                'agent_run_id' => $this->agentRunId,
            ]),
        ]);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'agent' => $schema->string()->description('Chave do agente de tela (ex.: partners, products).')->required(),
            'task' => $schema->string()->description('Instrução completa para o agente especializado.')->required(),
            'params' => $schema->object()->description('Parâmetros opcionais (partner_role, direction, etc.).'),
        ];
    }
}
