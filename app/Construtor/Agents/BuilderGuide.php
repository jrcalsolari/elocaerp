<?php

declare(strict_types=1);

namespace App\Construtor\Agents;

/**
 * Guias de técnica do runtime do Construtor, consultados sob demanda pelo agente (GetBuilderGuideTool).
 *
 * São padrões genéricos de como usar o runtime e o kit — nunca receitas de uma tela específica.
 */
final class BuilderGuide
{
    /**
     * @return array<string, string>
     */
    public static function topics(): array
    {
        return [
            'dados' => <<<'MD'
## Dados (APIs do ERP)
- Única porta HTTP: `requestApi({ method, path, query, body })` de `@/utils/apiV1Client`. Proibido fetch/axios/router.
- Paths literais `/api/v1/...` que existam no catálogo (SearchApiCatalogTool / InspectApiEndpointTool) ou `/api/v1/ext/{slug}`.
- Antes de usar campos, amostre (SampleApiEndpointTool ou InvestigateDataTool): nomes reais, tipos (valores monetários costumam vir como string → `Number(x ?? 0)`), campos de data, rótulos prontos (`*_label`, `*_name`).
- Respostas de lista vêm paginadas (`{ data, meta }`), nunca como array: sempre `normalizeListResponse(payload).data` antes de `map/reduce`.
- Lista: `normalizeListResponse(payload).data`; todas as páginas: `await loadAllPages({ path, query })` (já é o array de linhas; `.data` e `.meta` também existem); registro único: `unwrapApiRecord(await requestApi(...))`; paginação de tabela: `paginatorFromListResponse(payload)`.
- `meta.total` é a QUANTIDADE de registros (contagem barata com `per_page: 1`), nunca uma soma: totais de valor (R$) exigem somar o campo de valor de todos os registros (`loadAllPages`) ou usar um endpoint de resumo. Chamadas independentes em `Promise.all`.
- Períodos sempre relativos a `new Date()`; nunca ano fixo. Se o filtro vier vazio, amplie a janela.
- Estados: `loading`, `error` e vazio orientado (EmptyState) em toda carga.
- Mutação (POST/PATCH/DELETE): trate 422 (`error.response?.data?.errors`), mostre erros nos campos e recarregue os dados afetados.
MD,
            'graficos' => <<<'MD'
## Indicadores e gráficos
- `Metric`: `label`, `value` numérico, `format="currency"|"number"`, `hint`, `loading`. Nunca passe valor já formatado.
- `Chart`: `chartType="bar"|"line"|"pie"`, `title`, `format`, `loading`. Série única: `series=[{ label, value }]`. Comparar séries nas mesmas categorias (entradas × saídas por mês): `categories={meses}` + `series=[{ label, data: number[] }, …]`. Não importe Highcharts direto.
- Agregue antes de plotar: `groupByPeriod(rows, getDate, getValue, 'month')` para séries temporais (ordem cronológica), `topNWithOthers(items, 8)` para muitas categorias (um único "Outros"), `safeLabel` para rótulos vazios.
- Série única em bar/pie só mostra valores positivos; saldos negativos → line, ou séries múltiplas com `categories`.
- Cada indicador responde a uma pergunta de negócio diferente; não repita o mesmo número com nomes diferentes.
MD,
            'formularios' => <<<'MD'
## Formulários e modais
- Modal: `CompactFormModal` (`show`, `title`, `onClose`, opcional `subtitle`, `maxWidth`). Nunca overlay caseiro `fixed inset-0`.
- Todo campo tem rótulo visível: `<TextInput label="Descrição" value={...} onChange={...} required error={errors.description} />`.
  Outros campos (`Select`, `SearchSelect`, `CurrencyInput`, `MaskedInput`, `ToggleSwitch`) dentro de `<FormField label="…" htmlFor="id" error={…}>`.
- Grade: `<FormGrid>` com `FormField span={6|12}`; agrupe com `FormSection` quando houver muitos campos.
- `SearchSelect`: `options={rows.map((r) => ({ id: r.id, name: r.name }))}`, `value`, `onChange(id)`.
- Botões: `PrimaryButton` (salvar), `SecondaryButton` (cancelar), `DangerButton` + `useConfirm()` para ações destrutivas. Desabilite durante o envio.
- Nunca `<input>` nativo (exceto hidden).
MD,
            'tabelas' => <<<'MD'
## Tabelas
- `DataTable`: `columns=[{ key, label, sortable?, render? }]`, `paginator` (resposta paginada do servidor) ou `rows` (array já carregado/filtrado no cliente — nunca `data`), `loading`, `emptyState={{ title, message }}`, `onSort`, `onPageChange`, `onPerPageChange`.
- Relações aninhadas sempre com `render: (row) => row.partner?.name ?? '—'` (objeto direto quebra o React).
- Datas `formatDate`/`formatDateTime` (`@/utils/datetime`), moeda `formatMoney` (`@/utils/money`), status com `StatusBadge`.
- Ações por linha: `TableRowActions`.
MD,
            'kanban' => <<<'MD'
## Kanban
- `KanbanBoard` com colunas `{ key, label, ... }` (prop `label`, não `title`), `onCardMove(row, fromKey, toKey)` para arrastar e `cardActions` para menu.
- Entidade do ERP + colunas do usuário: tabela ext de colunas + tabela ext de posição (FK para a entidade e para a coluna); junte no cliente por id; coluna "Sem coluna" para itens sem posição; recarregue após cada mutação.
- Altura: raiz `flex h-full min-h-0 flex-col`, wrapper do board `min-h-0 flex-1 overflow-hidden`.
MD,
            'persistencia' => <<<'MD'
## Persistência própria (ext)
- Use as APIs do ERP para entidades que ele já tem. Só crie tabela ext (ManageExtTableTool) para dados que não existem (anotações, colunas de board, vínculos, cadastros auxiliares).
- Nunca simule persistência com `useState` quando o usuário espera ver o dado depois de recarregar.
- ext referencia entidades do ERP por FK (`partners.id`, `financial_titles.id`, `commercial_documents.id`, `products.id`…); a entidade do ERP não ganha campos novos.
MD,
            'layout' => <<<'MD'
## Layout e acabamento
- Raiz `space-y-6`; cabeçalho com título `text-2xl font-semibold`, subtítulo curto e ações à direita (`flex flex-wrap items-center justify-between gap-3`).
- Indicadores `grid gap-4 sm:grid-cols-2 xl:grid-cols-4`; gráficos `grid gap-4 lg:grid-cols-2`; ocupe a largura.
- Filtros numa barra (`flex flex-wrap gap-3 items-end`) com rótulos.
- O visual vem dos componentes do kit; Tailwind para layout e espaçamento. Suporte a dark mode (`dark:`) quando usar cores próprias.
- Telas grandes: separe em `components/*.tsx` e importe com caminho relativo.
MD,
        ];
    }

    public static function topic(string $name): ?string
    {
        $topics = self::topics();
        $key = mb_strtolower(trim($name));

        if (isset($topics[$key])) {
            return $topics[$key];
        }

        foreach ($topics as $topic => $content) {
            if (str_contains($topic, $key) || str_contains($key, $topic)) {
                return $content;
            }
        }

        return null;
    }
}
