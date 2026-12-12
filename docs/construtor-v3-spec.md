# Construtor v3 — Especificação técnica

Contrato único entre IA, backend, preview e publicação. Substitui schema JSON interpretado por **codegen TSX** compilado.

## Render modes

| Mode | Output | Runtime |
|------|--------|---------|
| `schema` (legado) | JSON schema v2 | `PageRenderer.jsx` |
| `codegen` (v3) | Arquivos TSX | `ConstrutorPageLoader` + compile gate |

Default: `codegen` para páginas novas.

## Codegen-first

- Output **sempre** arquivos TSX — nunca fallback JSON silencioso no pipeline v3
- Templates TSX parametrizados aceleram intents comuns (dashboard, CRUD); IA implementa o resto via playbook — **sem fallback hardcoded por domínio** (ex.: kanban)
- `applied=true` só após SecurityGate + CompileGate + QA passarem

## Contrato do Chart (codegen)

`@/Components/Chart` encapsula **Highcharts** (mesmo `HighchartsChart` + tema do Cockpit).

A Page passa `series={[{ label, value }]}`, `chartType` (`pie`|`bar`|`line`), opcional `format="currency"`, `loading` e `headerActions` (botão no canto direito do título, na mesma linha).

Proibido na Page: importar `highcharts` e o formato cru `series={[{ name: 'A Pagar', data: [1, 2, 3] }]}`.

Dashboards devem gravar `requestApi` em `useState` e passar o state a `Metric`/`Chart`. GET `/api/v1/financial-titles` aceita `type` (`payable`|`receivable`), `status`, `per_page`, `due_date_from` e `due_date_to`. A API devolve `status_label`, `type_label`, `partner_name` e `chart_of_account_name`; use esses campos na UI. Modal de detalhes: `CompactFormModal` — nunca overlay `fixed inset-0`.

Layout: métricas em grid 2–4 colunas; gráficos em `lg:grid-cols-2` (~320px de altura).

## Plano e confirmação

Pedidos grandes: `mode=plan` com **dois textos** — `planMarkdown` (operacional, o usuário confirma; sem rotas/API/componentes) e `planTechnicalMarkdown` (decisões de implementação; guardado no metadata, não exibido no chat) + “Posso montar essa tela agora?”. Só `mode=patch` após confirmação, ou em ajuste pequeno numa tela já existente.

## Kit visual obrigatório (codegen)

O agente gera **layout e dados**; o visual vem dos componentes do ERP (`resources/js/Components/*`). Tailwind só para grid/espaçamento.

**Catálogo completo:** `App\Construtor\Catalog\ComponentCatalog` — kit preferido + inventário literal (~156 arquivos) injetado no prompt. Componentes `shell` (AppTopBar, Cockpit, Auth, Construtor studio) existem no repo mas **não** devem ser usados em `Page.tsx` gerada.

| Precisa | Componente |
|---|---|
| listagem | `DataTable` + `emptyState` |
| métrica | `Metric` |
| gráfico | `Chart` |
| botões | `PrimaryButton`, `SecondaryButton`, `DangerButton` |
| modal | `CompactFormModal` |
| abas no formulário | `ModuleTabsShell` dentro do `CompactFormModal` |
| formulário | `InputLabel`, `TextInput`, `InputError`, `Checkbox`, `SearchSelect`, `CurrencyInput`, `FormField` |
| status | `StatusBadge` |
| kanban | `KanbanBoard` + `DefaultKanbanCardBody`; colunas custom → ext + playbook §10; mover via `cardActions` |
| confirmação | `useConfirm()` |

Proibido: `<table>` HTML, `MetricCard` local, gráfico caseiro, `<button>` nativo, `<input>` visível.

## Stack permitido

### Imports whitelist

Ver `config/construtor.php` → `codegen.allowed_imports`.

### API-first (RN-ELO-06)

Toda leitura/mutação via `requestApi` → `/api/v1/*` documentado em `ApiDocumentationCatalog` (catálogo compacto no prompt).

Domínios expostos incluem: parceiros, produtos/serviços, documentos comerciais (todos os `type`), financeiro, estoque, operação (envios/retornos/vistorias), fiscal, cadastros auxiliares, lookups, PDV, cockpit (métricas), usuários.

APIs externas: proxy `/api/v1/construtor/connections/{id}/proxy` — GET/POST/PATCH/DELETE conforme `allowed_operations`.

**Proibido:** rotas web, controllers Inertia, `fetch`/axios solto, `ConstrutorRuntimeController` para CRUD existente na API v1.

**Tabelas extensão (`ext_*`):** quando o pedido exigir persistência própria do tenant, o agente emite `schemaOperationsJson` (JSON declarativo — nunca PHP). Um compilador gera migrations no disco do tenant e expõe CRUD em `/api/v1/ext/{slug}` via `requestApi`.

`impossible=true` **somente** se o pedido exige alterar tabela núcleo do ERP ou domínio inexistente **e** não modelável como `ext_*` (não recuse chamados/estoque/serviços se o endpoint existe).

## Formato de saída do agente

```json
{
  "mode": "plan | patch | explain",
  "assistantMessage": "string",
  "impossible": false,
  "planMarkdown": "## O que você vai ver...",
  "planTechnicalMarkdown": "## Endpoints, ext, componentes...",
  "filesJson": "[{\"path\":\"pages/{id}/Page.tsx\",\"content\":\"...\"}]",
  "schemaOperationsJson": "[{\"action\":\"create_table\",\"slug\":\"...\",\"label\":\"...\",\"columns\":[...]}]",
  "operationsJson": "[{\"action\":\"update\",\"path\":\"...\",\"content\":\"...\"}]"
}
```

Instruções do agente: `CodegenPlaybook` + `CodegenSpec` + `ComponentCatalog` + `ApiDomainGuide` (injetados no prompt). O playbook ensina **decidir e implementar** qualquer pedido — sem receitas hardcoded por tela.

## SecurityGate — threat model

| Ameaça | Mitigação |
|--------|-----------|
| XSS | Block `dangerouslySetInnerHTML`, `javascript:` |
| CSRF bypass | Só `requestApi` (Sanctum) |
| IDOR / API abuse | `ApiPathValidator` vs catálogo |
| SSRF | `construtorOpenUrl()` + allowlist |
| Code injection | Block `eval`, `Function`, dynamic CDN import |
| Privilege escalation | Block `route(`, `router.post/delete` |

Camadas: CodegenSpec → AST → ApiPath → UrlAllowlist → CompileGate → Browser QA → Publish re-valida → Audit hash.

## Estrutura de persistência

```
construtor_pages.render_mode
construtor_page_files (page_id, path, content, hash)
construtor_page_versions.files_snapshot (JSON)
construtor_schema_tables (created_by_page_id → construtor_pages.id)
storage/.../construtor-schema/{migrations,models,schema.json}
```

**Exclusão de tela:** ao excluir uma `ConstrutorPage`, `SchemaPageCleanupService` remove tabelas `ext_*`, registros e artifacts **criados por aquela página** (`created_by_page_id`), atualiza `schema.json` e limpa arquivos de preview/sync. Tabelas ext de outras páginas não são afetadas.

## QA browser obrigatório

Nenhuma entrega done sem checklist visual no Studio + Network tab confirmando `/api/v1/` para CRUD.

Ver plano Construtor v3 — seção "Protocolo obrigatório de QA no browser".
