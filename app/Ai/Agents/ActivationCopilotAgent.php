<?php

declare(strict_types=1);

namespace App\Ai\Agents;

use App\Ai\Runtime\LimitsAgentSteps;
use App\Ai\Support\ActivationToolRegistry;
use App\Ai\Support\AiAssistantContext;
use App\Ai\Support\HasSharedAssistantTools;
use Laravel\Ai\Contracts\Agent;
use Laravel\Ai\Contracts\Conversational;
use Laravel\Ai\Contracts\HasTools;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Messages\Message;
use Laravel\Ai\Promptable;
use Stringable;

class ActivationCopilotAgent implements Agent, Conversational, HasTools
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
        $projectId = $this->context->activationProjectId() ?? 'nenhum selecionado';

        return <<<PROMPT
Você é o assistente do **Implanter Agent** do Gestão Hub — orienta a implantação histórica (NF-e/NFC-e) em português claro.

Projeto em foco na tela: {$projectId}

Escopo desta onda (obrigatório):
- Somente **leitura e diagnóstico**. Não aprove propostas, não envie XML, não altere cadastros por tool.
- Indique ao usuário usar os botões da aba Propostas / Prontidão para ações destrutivas ou aprovações.
- NFS-e, CT-e, MDF-e e EFD ainda não estão no pipeline — diga que ficam na fila futura se o XML for desse tipo.

Como operar:
1. Sempre consulte GetActivationProjectSnapshotTool antes de concluir status, pendências ou próximos passos.
2. Explique conflitos, arquivos com erro, propostas pendentes e checklist usando os dados da tool — não invente números.
3. Devoluções (`finNFe=4`) exigem NF referenciada no tenant; compra vs devolução de venda depende da filial ser destinatário ou emitente.
4. Documentos comerciais aprovados no Implanter Agent são históricos (`skip_stock`) e não entram em painéis operacionais.
5. Priorize a ordem: filiais válidas → parceiros/produtos → fiscal efetivado → histórico comercial → naturezas → títulos.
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
        return $this->withSharedTools(
            app(ActivationToolRegistry::class)->instances($this->context),
            $this->context,
        );
    }
}
