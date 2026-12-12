<?php

namespace App\Ai\Tools\Cockpit;

use App\Ai\Support\ScreenAgentRegistry;
use App\Ai\Support\ScreenAgentRunner;
use App\Ai\Tools\Concerns\AuthorizesErpTool;
use App\Models\AiConversation;
use App\Models\User;
use App\Services\Ai\ConversationCompactor;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Str;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Responses\AgentResponse;
use Laravel\Ai\Tools\Request;
use Stringable;

class DelegateToScreenAgentTool implements Tool
{
    use AuthorizesErpTool;

    public function __construct(
        private readonly ScreenAgentRegistry $registry,
        private readonly ScreenAgentRunner $runner,
        private readonly ?User $user = null,
        private readonly ?AiConversation $conversation = null,
        private readonly ?ConversationCompactor $compactor = null,
    ) {}

    public function description(): Stringable|string
    {
        return 'Delega a tarefa a um agente especializado de uma tela do ERP (mesmo agente do drawer IA da listagem). '
            .'Use para cadastro/alteração/exclusão/consulta de parceiros (agent=partners), passando partner_role quando souber '
            .'(clients, suppliers, etc.). Para etiquetas use agent=product-labels. '
            .'Cadastros financeiros: chart-of-accounts, cost-centers, payment-methods, financial-accounts. '
            .'Automações (cargo novo, fluxo, horário, varredura, evento, ligar ou desligar): agent=automation-studio. '
            .'Implantação histórica / Implanter Agent (NF-e XML, propostas, conflitos, prontidão): agent=activation — somente diagnóstico; '
            .'passe params.activation_project_id quando souber o projeto (UUID). Não delega aprovação de propostas. '
            .'Inclua na task todo contexto da conversa: CNPJ, nomes, endereços, medidas de etiqueta, confirmações. '
            .'Retorna answer (texto do agente), data (resultados das consultas dele, para citar números exatos) e pending_confirmation=true quando houver cartão de confirmação na UI. Pode delegar a mais de um agente no mesmo turno.';
    }

    public function handle(Request $request): Stringable|string
    {
        if ($error = $this->checkPermission('ai.use')) {
            return $error;
        }

        if ($this->user === null || $this->conversation === null || $this->compactor === null) {
            return $this->json(['error' => 'Delegação disponível apenas na sessão de voz ativa.']);
        }

        $agentKey = trim((string) $request->string('agent'));

        if ($agentKey === '') {
            return $this->json(['error' => 'Informe o agente (ex.: partners).']);
        }

        try {
            $definition = $this->registry->getForCompany($agentKey);
        } catch (\InvalidArgumentException) {
            return $this->json([
                'error' => "Agente '{$agentKey}' não encontrado.",
                'available_agents' => collect($this->registry->catalog())->pluck('key')->all(),
            ]);
        }

        $task = trim((string) $request->string('task'));

        if ($task === '') {
            return $this->json(['error' => 'Informe a tarefa completa para o agente especializado.']);
        }

        $params = $request->array('params');
        $params = is_array($params) ? $params : [];

        $history = $this->compactor->historyForAgent($this->conversation->fresh('messages'), excludeCurrentUserMessage: false);

        try {
            $response = $this->runner->run($agentKey, $this->user, $this->conversation, $task, $params, $history);
        } catch (\Throwable $exception) {
            report($exception);

            return $this->json([
                'agent' => $agentKey,
                'error' => 'O assistente da tela não conseguiu responder agora. Informe ao usuário e sugira tentar de novo ou usar a tela.',
            ]);
        }

        $context = $definition->buildContext(
            $params,
            is_array($this->conversation->context) ? $this->conversation->context : [],
        );

        $this->runner->persistResult($this->conversation, $response, $context, $agentKey);
        $this->conversation->refresh();

        $pending = is_array($this->conversation->pending_approvals)
            ? $this->conversation->pending_approvals
            : [];

        return $this->json([
            'agent' => $agentKey,
            'agent_label' => $definition->label(),
            'answer' => trim($response->text) ?: 'Pronto.',
            'data' => $this->toolData($response),
            'pending_confirmation' => $response->hasPendingApprovals(),
            'confirmation_message' => $response->hasPendingApprovals() ? (end($pending)['message'] ?? null) : null,
            'preview' => $response->hasPendingApprovals() ? (end($pending)['preview'] ?? null) : null,
        ]);
    }

    /**
     * Resultados das consultas do agente especializado, para a GIA citar números exatos sem nova consulta.
     *
     * @return list<array{tool: string, result: mixed}>
     */
    private function toolData(AgentResponse $response): array
    {
        return collect($response->steps)
            ->flatMap(fn ($step) => $step->toolResults)
            ->reject(fn ($result) => preg_match('/^(Describe|Get\w*Schema)/', (string) $result->name) === 1)
            ->map(fn ($result) => [
                'tool' => (string) $result->name,
                'result' => Str::limit(is_string($result->result) ? $result->result : json_encode($result->result, JSON_UNESCAPED_UNICODE), 1500),
            ])
            ->take(-4)
            ->values()
            ->all();
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'agent' => $schema->string()->description('Chave do agente de tela (ex.: partners)')->required(),
            'task' => $schema->string()->description('Pedido completo com contexto para o agente especializado')->required(),
            'params' => $schema->object()->description('Parâmetros opcionais, ex.: {"partner_role":"clients"}'),
        ];
    }
}
