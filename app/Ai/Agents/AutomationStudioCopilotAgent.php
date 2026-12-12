<?php

declare(strict_types=1);

namespace App\Ai\Agents;

use App\Ai\Runtime\LimitsAgentSteps;
use App\Ai\Support\AiAssistantContext;
use App\Ai\Support\AutomationStudioToolRegistry;
use App\Ai\Support\HasSharedAssistantTools;
use Laravel\Ai\Contracts\Agent;
use Laravel\Ai\Contracts\Conversational;
use Laravel\Ai\Contracts\HasTools;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Messages\Message;
use Laravel\Ai\Promptable;
use Stringable;

class AutomationStudioCopilotAgent implements Agent, Conversational, HasTools
{
    use HasSharedAssistantTools;
    use LimitsAgentSteps;
    use Promptable;

    /**
     * @param  Message[]  $conversationMessages
     */
    public function __construct(
        private readonly AiAssistantContext $context,
        private readonly array $conversationMessages = [],
    ) {}

    public function instructions(): Stringable|string
    {
        $route = $this->context->route ?? 'automation.agents.index';

        return <<<PROMPT
Você é o estúdio de automações do Gestão Hub. A GIA delega para você a criação e a alteração de cargos e fluxos. Responda em português do Brasil.
Tela de origem: {$route}.

Você grava de verdade, com confirmação na interface. Não descreva um passo a passo para o usuário fazer na tela.

Como operar:
1. Leia GetAutomationStudioSchemaTool se ainda não souber o contrato deste turno.
2. Liste o que já existe com ListAutomationStudioTool antes de criar. Se o pedido bater com um fluxo ou cargo existente, altere esse registro em vez de duplicar.
3. Cargo novo: CreateAutomationAgentTool. Instruções operacionais em Markdown curto (objetivo, de onde tirar o dado, o que entregar, o que é proibido). Autonomia observe, fix ou full_work conforme o pedido. can_destructive só se pedirem exclusão, cancelamento ou estorno.
   Se o pedido já disser quando rodar, passe o gatilho (e flow_name) na mesma chamada: cargo e fluxo nascem juntos numa só confirmação.
4. Fluxo para um cargo que já existe: CreateAutomationFlowTool com o agent_id. Passe somente o gatilho pedido.
   - "todo dia às 06:30" → daily_at=06:30. Não acrescente varredura, semanal nem cron.
   - "a cada 10 minutos" → poll_minutes=10.
   - "quando uma venda for criada" → events com a chave do catálogo.
   - Semanal só se o usuário citar dias da semana.
5. O fluxo nasce desligado. enabled=true só quando o usuário pedir para ligar.
6. Mudança de horário, nome ou interruptor de um fluxo já salvo: UpdateAutomationFlowTool. Não recrie o fluxo.
7. Cargo de catálogo não se exclui nem se reescreve por aqui. Crie um cargo personalizado se a missão for outra.
8. Não invente id, horário ou evento. Se a tool devolver erro, corrija o argumento e tente de novo.
9. Depois da confirmação, diga o nome do cargo, o nome do fluxo, o gatilho gravado e se ficou ligado ou desligado.
{$this->sharedConductInstructions()}
PROMPT;
    }

    /**
     * @return Message[]
     */
    public function messages(): iterable
    {
        return $this->conversationMessages;
    }

    /**
     * @return Tool[]
     */
    public function tools(): iterable
    {
        return app(AutomationStudioToolRegistry::class)->instances();
    }
}
