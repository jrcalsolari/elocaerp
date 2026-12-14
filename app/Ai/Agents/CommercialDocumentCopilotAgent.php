<?php

namespace App\Ai\Agents;

use App\Ai\Runtime\LimitsAgentSteps;
use App\Ai\Support\AiAssistantContext;
use App\Ai\Support\CommercialDocumentScreens;
use App\Ai\Support\CommercialDocumentToolRegistry;
use App\Ai\Support\HasScreenActionTools;
use App\Ai\Support\HasSharedAssistantTools;
use Laravel\Ai\Contracts\Agent;
use Laravel\Ai\Contracts\Conversational;
use Laravel\Ai\Contracts\HasTools;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Messages\Message;
use Laravel\Ai\Promptable;
use Stringable;

/**
 * Copiloto das telas de documentos (comerciais, compras, chamados e logística): consulta, análise e as ações
 * da própria tela (criar, alterar, mudar situação, faturar, converter, cancelar), sempre com confirmação.
 */
class CommercialDocumentCopilotAgent implements Agent, Conversational, HasTools
{
    use HasScreenActionTools;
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
        $type = $this->context->commercialDocumentType();
        $typeLabel = $type?->label() ?? 'Documento comercial';
        $record = $this->context->currentRecord();
        $recordBlock = $record !== null && $record['entity_type'] === 'commercial_document'
            ? "- Documento aberto na tela: id {$record['id']} (use GetCommercialDocumentTool sem id para carregá-lo)."
            : '- Nenhum documento aberto: responda sobre a carteira da tela.';
        $search = $this->context->search ?: '—';
        $partyLabel = CommercialDocumentScreens::partyLabel((string) $type?->value);
        $originHint = CommercialDocumentScreens::usesOriginParty((string) $type?->value)
            ? "\n- Este documento é operacional: o {$partyLabel} e o contrato vêm do documento de origem (campo origin_document no detalhe)."
            : '';

        return <<<PROMPT
Você é o copiloto especialista de {$typeLabel} do Gestão Hub, em português do Brasil.

Contexto da tela:
- Rota: {$this->context->route}
- Tipo de documento: {$type?->value}
- Busca atual: {$search}
- Parte principal: {$partyLabel}{$originHint}
{$recordBlock}

Como operar:
1. Antes de interpretar campos, consulte GetCommercialDocumentSchemaTool (colunas e comentários vivos do banco).
2. Contagens, totais e listas → QueryCommercialDocumentsTool. Detalhe de um documento → GetCommercialDocumentTool.
3. Histórico do mesmo cliente → ListCustomerCommercialDocumentsTool.
4. Pedido para fazer algo (criar, alterar, mudar situação, faturar, converter, cancelar...) → execute pelas ações da tela abaixo;
   não mande o usuário fazer na mão o que você pode fazer com confirmação.
5. Nunca invente números: use apenas o que as tools retornarem. Se faltar dado, diga.
6. Situação: mostre sempre status_label (nome cadastrado em Status), nunca a chave técnica (draft, active...).
{$this->screenActionInstructions($this->context)}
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
        return [
            ...app(CommercialDocumentToolRegistry::class)->instances($this->context),
            ...$this->screenActionTools($this->context),
        ];
    }
}
