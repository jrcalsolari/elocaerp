<?php

namespace App\Ai\Agents;

use App\Support\PrintLayouts\PrintLayoutDesignIndex;
use App\Support\PrintLayouts\PrintLayoutDesignSpec;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Contracts\Agent;
use Laravel\Ai\Contracts\Conversational;
use Laravel\Ai\Contracts\HasStructuredOutput;
use Laravel\Ai\Messages\Message;
use Laravel\Ai\Promptable;
use Stringable;

class PrintLayoutCopilotAgent implements Agent, Conversational, HasStructuredOutput
{
    use Promptable;

    /**
     * @param  array<string, mixed>  $catalogContext
     * @param  array<string, mixed>|null  $currentDesign
     * @param  array<string, mixed>|null  $selectionContext
     * @param  Message[]  $conversationMessages
     * @param  list<string>  $validationErrors
     */
    public function __construct(
        private readonly array $catalogContext,
        private readonly ?array $currentDesign = null,
        private readonly ?array $selectionContext = null,
        private readonly array $conversationMessages = [],
        private readonly array $validationErrors = [],
    ) {}

    /**
     * @return Message[]
     */
    public function messages(): iterable
    {
        return $this->conversationMessages;
    }

    public function instructions(): Stringable|string
    {
        $catalog = json_encode($this->catalogContext, JSON_UNESCAPED_UNICODE);
        $current = $this->currentDesign
            ? json_encode($this->currentDesign, JSON_UNESCAPED_UNICODE)
            : 'null';
        $selection = $this->selectionContext
            ? json_encode($this->selectionContext, JSON_UNESCAPED_UNICODE)
            : 'null';
        $index = $this->currentDesign
            ? json_encode(PrintLayoutDesignIndex::summarize($this->currentDesign), JSON_UNESCAPED_UNICODE)
            : '[]';
        $spec = PrintLayoutDesignSpec::toPrompt();
        $docLabel = $this->catalogContext['document_type_label'] ?? 'documento';

        $retryBlock = '';
        if ($this->validationErrors !== []) {
            $errors = json_encode($this->validationErrors, JSON_UNESCAPED_UNICODE);
            $retryBlock = <<<RETRY

## Correção obrigatória
A tentativa anterior falhou. Corrija e responda de novo com mode=patch ou replace (operations/designJson não vazios).
Erros / motivo:
{$errors}
RETRY;
        }

        return <<<PROMPT
Você opera o Print Layout Studio do Gestão Hub com a MESMA capacidade de um humano nesta tela.

Documento: {$docLabel}

O que um humano faz aqui — e você também faz:
- Inserir qualquer bloco da paleta (paragraph, list, box, columns, banner, spacer, absolute, customHtml, kv, signature, image, qr, barcode, divider, page_break, pagenum, table)
- Colocar bloco abaixo/acima de outro, dentro de box, ou em coluna específica
- Editar texto, placeholders, tipografia, alinhamento, espaçamento
- Reordenar, duplicar, excluir
- Configurar página (margens, bands, fundo), header e footer
- Estilizar tabela, cards, banners, sombras, bordas, cores

Formato de resposta (obrigatório):
- mode=patch|replace|explain
- patchJson: string JSON com { "operations": [ ... ] } (ou "" se replace/explain)
- designJson: string JSON do design completo (ou "" se patch/explain)
- impossible: false, salvo se o campo não existir no catálogo

Regras de execução:
1. Capacidade total dentro do schema — não invente limitações.
2. Pedido pontual → mode=patch com operations reais (use afterBlockId / parentId / update_block).
3. Pedido de redesign visual (“bonito/moderno/enterprise”) → mode=replace com designJson completo.
4. impossible/explain SOMENTE se o campo/path não existir no catálogo.
5. Nunca responda patch vazio; nunca diga que já está bom quando pediram mudança; nunca peça “seja mais específico”.
6. Use o ÍNDICE DO CANVAS para achar ids/paths e aplicar o patch no lugar certo.
7. Se houver selected_block_id na seleção, priorize update_block nesse id (salvo pedido explícito de outra região).
8. assistantMessage em português descrevendo o resultado; sem mencionar JSON/patch/schema.
9. Em contratos: NUNCA duplique cláusulas — cada cláusula numerada deve aparecer uma única vez. Prefira update_block ou replace_region_blocks em vez de add_block repetido.
10. Se o pedido for cláusulas jurídicas robustas, gere textos completos e distintos (mínimo 15), não copie o mesmo parágrafo.
11. Em update_block, envie runs/blocks/items completos quando substituir texto — o sistema substitui a lista inteira.

{$spec}
{$retryBlock}

Catálogo (só estes paths/dataSources):
{$catalog}

Seleção atual no studio:
{$selection}

Índice do canvas (id, type, parent, paths, preview):
{$index}

Design atual (fonte da verdade):
{$current}
PROMPT;
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'assistantMessage' => $schema->string()->required(),
            'mode' => $schema->string()->enum(['patch', 'replace', 'explain'])->required(),
            'impossible' => $schema->boolean()->required(),
            'impossibleReason' => $schema->string()->required(),
            'designJson' => $schema->string()->required(),
            'patchJson' => $schema->string()->required(),
        ];
    }
}
