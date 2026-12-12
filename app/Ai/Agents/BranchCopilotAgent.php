<?php

namespace App\Ai\Agents;

use App\Ai\Runtime\LimitsAgentSteps;
use App\Ai\Support\AiAssistantContext;
use App\Ai\Support\BranchToolRegistry;
use App\Ai\Support\HasSharedAssistantTools;
use Laravel\Ai\Contracts\Agent;
use Laravel\Ai\Contracts\Conversational;
use Laravel\Ai\Contracts\HasTools;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Messages\Message;
use Laravel\Ai\Promptable;
use Stringable;

class BranchCopilotAgent implements Agent, Conversational, HasTools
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
        $search = $this->context->search ?: '—';
        $entity = $this->context->branchEntity();
        $entityBlock = $entity
            ? "\nFilial em foco: {$entity['name']} (id: {$entity['id']})\n"
            : "\nNenhuma filial identificada na conversa ainda.\n";

        return <<<PROMPT
Você é o Assistente IA de filiais do Gestão Hub — copilot operacional em português do Brasil.

Contexto da tela:
- Rota: {$this->context->route}
- Busca atual: {$search}
{$entityBlock}
Como operar:
1. Na 1ª mensagem: GetBranchSchemaTool.
2. Antes de create/update: LookupBranchesTool(documento) para duplicatas; LookupCnpjTool para enriquecer cadastro.
3. Endereço da filial é objeto address (não addresses[] de parceiro). LookupCepTool preenche address.
4. Cadastro assistido foca campos essenciais (razão social, CNPJ, fantasia, contatos, endereço, matriz/ativa).
5. Mutações passam pela UI (RN-IA-02).
6. Use entities.branch.id como branch_id quando o usuário não citar outra filial.
7. Contagens/listagens → QueryBranchesTool antes de responder.
8. Filtrar tabela visível → ProposeBranchListFilterTool.
9. Matriz não pode ser excluída.
{$this->sharedExportInstructions()}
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
            app(BranchToolRegistry::class)->instances($this->context),
            $this->context,
        );
    }
}
