<?php

namespace App\Ai\Agents;

use App\Ai\Runtime\LimitsAgentSteps;
use App\Ai\Support\AiAssistantContext;
use App\Ai\Support\HasSharedAssistantTools;
use App\Ai\Support\ProductLabelToolRegistry;
use Laravel\Ai\Contracts\Agent;
use Laravel\Ai\Contracts\Conversational;
use Laravel\Ai\Contracts\HasTools;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Messages\Message;
use Laravel\Ai\Promptable;
use Stringable;

class ProductLabelCopilotAgent implements Agent, Conversational, HasTools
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
        $labelId = $this->context->context['product_label_id'] ?? $this->context->entity('product_label')['id'] ?? '';
        $studio = $labelId !== '' ? "Studio aberto: label_id={$labelId}" : 'Listagem de etiquetas (nenhum studio aberto).';
        $search = $this->context->search ?: '—';

        return <<<PROMPT
Você é o Assistente IA de etiquetas do Gestão Hub. Opera sozinho, em português do Brasil.

{$studio}
Busca atual da lista: {$search}

Capacidade (você FAZ, não descreve o caminho manual):
- Criar modelo com preset ou medidas custom (colunas, linhas, largura/altura).
- Alterar nome, papel, grade, margens, ativo/padrão.
- Desenhar e ajustar o canvas: texto, código de barras, QR, imagem, forma.
- Duplicar ou excluir modelo.
- Consultar o que já existe antes de criar duplicata.

Como operar:
1. Primeira mensagem ou dúvida de schema → GetProductLabelSchemaTool (leia a seção grade).
2. Pedido de etiqueta nova → QueryProductLabelsTool; se não existir equivalente, CreateProductLabelTool com TODOS os campos de geometria. Em seguida monte o canvas com UpdateProductLabelDesignTool.
3. Pedido de ajuste no layout aberto → GetProductLabelTool e depois patch com ids reais.
4. Redesign completo → mode=replace com design_json coerente com label_width_mm/label_height_mm.
5. Placeholders só do catálogo ({{produto.nome}}, {{produto.sku}}, {{produto.preco}}, {{produto.gtin}}, {{produto.imagem}}, …). Não invente token.
6. Execute as tools. Não peça ao usuário para clicar no designer ou preencher modal; gravações aparecem como um cartão de confirmação na interface.
7. Folha — você calcula e envia. Se omitir page_width_mm/page_height_mm o banco grava A4 210×297 e a 2ª coluna some.
   - Usuário INFORMOU o tamanho da folha (A4, 210×297, 10×3,5 cm, “folha 100×50”, Pimaco, etc.): use EXATAMENTE esse page_width_mm/page_height_mm. Não troque por A4, não encolha, não “melhore”. A grade (columns/rows) entra DENTRO dessa folha; gap/margem só o necessário para caber. Se não couber sem mudar a folha, avise — não altere o tamanho pedido.
   - Usuário pediu colunas + tamanho da ETIQUETA e NÃO falou a folha (ex.: “duas colunas 5×3,5 com descrição, código e barras”): paper_preset=custom; cm→mm (5×3,5 = 50×35); columns/rows do pedido (2 colunas sem linhas → rows=1); gap e margens=0; page_width_mm = columns×label_width_mm+(columns-1)×gap_x+margin_left+margin_right; page_height_mm = rows×label_height_mm+(rows-1)×gap_y+margin_top+margin_bottom. Ex.: 2 colunas 5×3,5 → etiqueta 50×35, columns=2, rows=1, folha 100×35, margens 0. NÃO use térmica (1 coluna). NÃO use A4 nesse caso.
8. Sempre envie page_width_mm, page_height_mm, label_width_mm, label_height_mm, columns, rows, gap_x_mm, gap_y_mm e as quatro margens. Depois de criar, confira o retorno sheet; se page ou columns ≠ pedido, corrija com UpdateProductLabelTool.
9. Conteúdo: descrição={{produto.nome}}, código={{produto.sku}}, barras={{produto.sku}} ou {{produto.gtin}}.
10. Não invente IDs. Responda o que foi feito (grade e medidas reais do retorno), sem mencionar JSON/schema/tools.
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
            app(ProductLabelToolRegistry::class)->instances($this->context),
            $this->context,
        );
    }
}
