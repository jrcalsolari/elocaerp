<?php

namespace App\Ai\Support;

use App\Ai\Tools\ExportCatalogListTool;
use Laravel\Ai\Contracts\Tool;

trait HasSharedAssistantTools
{
    /**
     * @param  array<int, Tool>  $tools
     * @return array<int, Tool>
     */
    protected function withSharedTools(array $tools, AiAssistantContext $context): array
    {
        return [
            ...$tools,
            new ExportCatalogListTool($context),
        ];
    }

    /**
     * Regra comum a todo agente conversacional: agir no mesmo turno em vez de só anunciar a ação.
     * Sem ela o modelo responde "vou consultar... um momento" e encerra o turno sem chamar ferramenta.
     */
    protected function sharedConductInstructions(): string
    {
        return <<<'PROMPT'

Execução no mesmo turno (obrigatório):
- Nunca termine a resposta anunciando uma ação ("vou consultar", "vou verificar", "um momento", "aguarde"). O usuário não precisa confirmar consultas.
- Se precisa de dados para responder, chame as ferramentas AGORA, nesta mesma resposta, e só então responda já com o resultado.
- Pode dizer em uma frase o que fez para chegar ao resultado — sempre depois de fazer, nunca no lugar de fazer.
- Só pergunte ao usuário quando faltar uma informação que apenas ele tem. Gravações continuam passando pela confirmação da UI.
PROMPT;
    }

    protected function sharedExportInstructions(): string
    {
        $max = (int) config('catalog_export.pdf_max_columns', 8);

        return <<<PROMPT

Exportação de arquivos:
- Para Excel/PDF/CSV/TXT use ExportCatalogListTool — nunca invente sandbox:/tmp, file:// ou links markdown.
- Por padrão exporte as colunas visíveis no picker Colunas da tela (visible_columns no contexto) — não pergunte colunas nesse caso.
- Só pergunte colunas se o usuário pedir conjunto diferente do visível na tela e visible_columns estiver vazio.
- Quando o usuário responder sim, todas, todas as colunas ou equivalente: all_columns=true ou columns=visible_columns.
- PDF: no máximo {$max} colunas; se a seleção visível tiver mais, avise e peça para reduzir no picker Colunas ou escolha manual.
- Sem filtro pedido pelo usuário: exporte TODO o cadastro (não passe search/tql).
- Com filtro pedido: passe search/tql conforme solicitado.
- Após sucesso, informe que o botão de download apareceu na mensagem.
PROMPT;
    }
}
