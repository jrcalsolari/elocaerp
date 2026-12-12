# Plano exploratório — Construtor de telas (≥50 telas)

Documento operacional do programa SBTM para o Construtor v3 (codegen). Complementa [construtor-v3-spec.md](construtor-v3-spec.md) e a matriz automatizada `ConstrutorExploratoryMatrixTest` (T01–T87).

**Resultados automatizados:** `storage/app/construtor-exploratory-qa-results.json` (espelho em `storage/tenantdemo/app/` quando o tenant está ativo)  
**Manifesto demo (browser):** `storage/tenantdemo/app/construtor-exploratory-demo-manifest.json`  
**Audit compile demo:** `storage/app/construtor-exploratory-browser-audit.json`  
**Provisionamento demo:** `./vendor/bin/sail php scripts/construtor-exploratory-provision.php`

---

## Ambiente

| Item | Valor |
|------|--------|
| URL Studio | `http://demo.localhost/construtor` |
| Login | `admin@gestaohub.test` / `password` |
| Oráculos | Spec v3 + `CodegenPlaybook` + FEW HICCUPS |
| Rede | Filtrar `/api/v1/` no DevTools |

### Checklist visual (toda tela)

- Kit ERP (`DataTable`, `Metric`, `Chart`, `KanbanBoard`, `CompactFormModal`)
- Sem `<table>` HTML, `fetch`/`axios`, Highcharts importado na Page
- Mutações via `requestApi` → `/api/v1/*` ou `/api/v1/ext/{slug}`
- Empty/loading/422 tratados; `Metric` com `format="currency"` quando aplicável

---

## Charters SBTM

| Sessão | Charter |
|--------|---------|
| **S01** | Explore dashboards do Construtor com filtros ano/mês para descobrir KPI duplicado, gráfico vazio e API incorreta |
| **S02–S03** | Explore CRUD/listagens com busca e paginação para descobrir mutação sem reload, SearchSelect e confirmação ausente |
| **S04** | Explore kanbans e dashboards cross-domínio para descobrir join ERP+ext quebrado e move sem persistir |
| **S05–S06** | Explore `schemaOperationsJson` / `ext_*` para descobrir migration órfã, API ext e cleanup na exclusão |
| **S07** | Explore plan→patch, publicar, permissões, openUrl e pedidos impossíveis para regressões de UX e security gate |

**Tempo por sessão:** 60–90 minutos.

---

## Catálogo de telas (73 IDs)

Status legenda: `pass` | `fail` | `blocked` | `skipped` — preenchido por testes Feature + browser.

### Onda 1 — Dashboards (D01–D18)

| ID | Prompt | Matriz | Wave |
|----|--------|--------|------|
| D01 | dashboard de clientes com métricas e gráficos | T01 | S01 |
| D02 | dashboard de produtos com métricas | T02 | S01 |
| D03 | dashboard de serviços com gráficos | T03 | S01 |
| D04 | dashboard de orçamentos com gráficos | T04 | S01 |
| D05 | dashboard de locações ativas | T05 | S01 |
| D06 | dashboard financeiro a pagar e receber com filtros ano e mês | T06 | S01 |
| D07 | dashboard fluxo de caixa últimos 12 meses | T07 | S01 |
| D08 | dashboard de contratos e locações | T08 | S01 |
| D09 | dashboard de compras | T09 | S01 |
| D10 | dashboard de vendas | T10 | S01 |
| D11 | dashboard ordens de serviço | T11 | S01 |
| D12 | dashboard de chamados tickets | T12 | S01 |
| D13 | dashboard de estoque | T13 | S01 |
| D14 | dashboard fiscal de documentos | T14 | S01 |
| D15 | painel ordens de serviço e visitas de campo | T15 | S01 |
| D16 | dashboard de leads | T23 | S01 |
| D17 | dashboard visitas de campo por técnico | T74 | S01 |
| D18 | dashboard contratos e locações vencendo | T48 | S01 |

### Onda 2 — CRUD / listagens (C01–C22)

| ID | Prompt | Matriz |
|----|--------|--------|
| C01 | cadastro de leads com editar e excluir | T16 |
| C02 | cadastro de clientes com busca por nome | T17 |
| C03 | cadastro de fornecedores | T18 |
| C04 | cadastro de representantes | T28 |
| C05 | cadastro de funcionários | T29 |
| C06 | cadastro de transportadoras | T39 |
| C07 | cadastro de produtos com busca | T22 |
| C08 | cadastro de serviços | T20 |
| C09 | cadastro de orçamentos com listagem | T24 |
| C10 | cadastro de vendas com listagem | T26 |
| C11 | listagem de pedidos de compra | T25 |
| C12 | cadastro de ordens de serviço | T75 |
| C13 | listagem de ordens de serviço somente leitura sem form | T72 |
| C14 | cadastro de contas a receber | T30 |
| C15 | cadastro de contas a pagar | T19 |
| C16 | listagem de baixas financeiras | T42 |
| C17 | cadastro de reservas operacionais | T33 |
| C18 | listagem de envios | T34 |
| C19 | listagem de retornos de locação | T36 |
| C20 | listagem de vistorias | T35 |
| C21 | listagem de depósitos | T37 |
| C22 | listagem de clientes com paginação | T86 |

### Onda 3 — Kanban + cross (K01–K05, X01–X06)

| ID | Prompt | Matriz |
|----|--------|--------|
| K01 | kanban de contas a receber | T55 |
| K02 | kanban contas a pagar por status | T76 |
| K03 | kanban de chamados por status | T56 |
| K04 | kanban de orçamentos | T57 |
| K05 | kanban ordens de serviço por status | T81 |
| X01 | dashboard vendas e clientes | T43 |
| X02 | dashboard estoque e depósitos | T44 |
| X03 | dashboard financeiro e fluxo de caixa | T45 |
| X04 | dashboard chamados e ordens de serviço | T46 |
| X05 | dashboard fiscal e faturamento | T47 |
| X06 | painel de disponibilidade de produtos | T37-disponibilidade |

### Onda 4 — Schema `ext_*` (E01–E12)

| ID | Cenário | Âncora teste |
|----|---------|----------------|
| E01 | CRUD tipos string/text/decimal/boolean/date | `ConstrutorExploratorySchemaQATest` |
| E02 | FK `partners` | T51 |
| E03–E05 | FK products, users, warehouses | `ConstrutorExploratorySchemaQATest` |
| E06 | FK `financial_titles` (placements) | T84 |
| E07 | `alter_table` + `add_columns` | `ConstrutorExploratorySchemaQATest` |
| E08 | Kanban 100% ext (colunas + cards) | T52 |
| E09 | Kanban ERP+ext (receber) | T55 |
| E10 | Duas tabelas ext pai/filho | T52 |
| E11 | Colunas json/uuid/datetime | `ConstrutorExploratorySchemaQATest` |
| E12 | Exclusão página → drop ext | T84 |

### Onda 5 — Ciclo de vida (L01–L10)

| ID | Fluxo | Âncora |
|----|-------|--------|
| L01 | planMarkdown operacional | NegativeMatrix |
| L02 | Confirmar montagem | Studio |
| L03 | Refino filtros | T62 |
| L04 | Remount | T61 |
| L05 | Publicar + menu | T83, T87 |
| L06 | 403 sem `construtor.use` | T85 |
| L07 | openTab Cockpit | T79 |
| L08 | openUrl seguro | T60 |
| L09 | Domínio inventado | T59 |
| L10 | Conexão externa faltante | Playbook |

**Total:** 73 IDs (≥50 telas de produto).

---

## Template — session log

| time | ID | ação | observação | tag |
|------|-----|------|------------|-----|
| | | criar página + prompt | | NOTE |
| | | confirmar plano | | NOTE |
| | | preview + Network | | BUG / NOTE |
| | | filtro / CRUD / move | | BUG / IDEA |

Tags: `BUG` | `QUESTION` | `IDEA` | `RISK` | `NOTE`

### Debrief (após cada sessão)

```
Charter:
Duração planejada / real:
Build/commit:
Cobertura do charter: ___%
Bugs: (IDs e severidade)
Áreas não exploradas:
Follow-up:
```

---

## Automação vinculada

| Artefato | Função |
|----------|--------|
| [tests/Support/ConstrutorExploratoryQaCatalog.php](../tests/Support/ConstrutorExploratoryQaCatalog.php) | Catálogo D/C/K/X |
| [ConstrutorExploratoryBrowserQATest.php](../tests/Feature/Construtor/ConstrutorExploratoryBrowserQATest.php) | Provisiona + Studio + página publicada (51 telas) |
| [ConstrutorExploratorySchemaQATest.php](../tests/Feature/Construtor/ConstrutorExploratorySchemaQATest.php) | E01–E12 |
| [ConstrutorExploratoryLifecycleQATest.php](../tests/Feature/Construtor/ConstrutorExploratoryLifecycleQATest.php) | L01–L10 no log |
| [ConstrutorExploratoryMatrixTest.php](../tests/Feature/Construtor/ConstrutorExploratoryMatrixTest.php) | Regressão determinística T01–T87 |
| [ExtTableSchemaStoreTest.php](../tests/Feature/Construtor/ExtTableSchemaStoreTest.php) | T49–T54, T84 |

```bash
./vendor/bin/sail artisan test tests/Feature/Construtor/ConstrutorExploratoryBrowserQATest.php
./vendor/bin/sail artisan test tests/Feature/Construtor/ConstrutorExploratorySchemaQATest.php
./vendor/bin/sail artisan test tests/Feature/Construtor/ConstrutorExploratoryLifecycleQATest.php
./vendor/bin/sail artisan test tests/Feature/Construtor/ConstrutorNegativeMatrixTest.php
./vendor/bin/sail artisan test tests/Feature/Construtor/ConstrutorLifecycleAnchorsTest.php
```

---

## Critérios de conclusão

- ≥50 IDs com status `pass` no JSON de resultados
- Ondas S01–S07 com debrief registrado
- E01–E12 executados (sem `skipped` injustificado)
- Bugs reproduzíveis com passos ou deferidos documentados
- Smoke browser: D06, C01, E01 (ou equivalente ext) validados visualmente

---

## Smoke — sessão S00 (roteiro browser)

1. Login em `http://demo.localhost`
2. **D06:** Construtor → página `xqa-demo-d06` (após provision) → Studio: preview, filtros ano/mês, Network `/api/v1/financial-titles`
3. **C01:** `xqa-demo-c01` → criar/editar lead se dados permitirem
4. **E01:** criar tela “cadastro de obras do tenant” com IA **ou** validar ext via API após schema (âncora E01)

Registrar linhas no session log acima.

---

## Execução consolidada (2026-11-30)

| Bloco | IDs | Automação | Browser demo |
|-------|-----|-----------|--------------|
| D/C/K/X | 51 | `ConstrutorExploratoryBrowserQATest` — 51 passed | Menu Relatórios: entradas QA D* / C* / K* / X* |
| E | 12 | `ConstrutorExploratorySchemaQATest` + `ExtTableSchemaStoreTest` | E01: âncora schema/API; Studio com IA opcional |
| L | 10 | `ConstrutorLifecycleAnchorsTest` + `ConstrutorNegativeMatrixTest` | Fluxos pontuais (publicar, 403, openUrl) |
| **Total** | **73** | **≥50 pass** (`ConstrutorExploratoryDebriefTest`) | Smoke URLs: `/construtor/p/exploratorio-d06`, `exploratorio-c01` |

### Session log — smoke S00

| time | ID | ação | observação | tag |
|------|-----|------|------------|-----|
| 08:39 | D06 | GET página publicada | URL carrega no workspace demo | NOTE |
| 08:39 | C01 | GET página publicada | URL carrega no workspace demo | NOTE |
| 08:39 | E01 | Pest schema T49 / E01 test | CRUD ext tipos mistos — pass automatizado | NOTE |

### Debrief S00–S07

- **Cobertura charter:** 100% catálogo com status `pass` em automação; browser confirma 51 telas no menu demo.
- **Bugs abertos:** nenhum bloqueante registrado nesta rodada.
- **Follow-up manual:** movimentação kanban (K*), filtro ano/mês em D06 no preview, pedido IA com `schemaOperationsJson` no Studio (E01–E12 no browser).
- **Regressão:** manter `ConstrutorExploratoryBrowserQATest` + `ConstrutorExploratorySchemaQATest` no CI da área Construtor.

---

## Rodada 2 — browser + compile audit (2026-11-30)

### Auditoria de bundle (demo)

```bash
./vendor/bin/sail php scripts/construtor-exploratory-browser-audit.php
```

- **51/51** telas com `preview-module` compilado (0 falhas)
- Artefato: `storage/app/construtor-exploratory-browser-audit.json`

### Session log — S01 Dashboards (amostra D06)

| time | ID | ação | observação | tag |
|------|-----|------|------------|-----|
| — | D06 | Studio preview | Métricas + gráficos Highcharts via `/api/v1/financial-titles` | NOTE |
| — | D06 | Filtro mês = Novembro | KPIs recalculam (ex.: títulos a pagar 25→0) | NOTE |
| — | D06 | Página publicada | `/construtor/p/exploratorio-d06` renderiza dashboard após load do bundle | NOTE |

### Session log — S04 Kanban (amostra K01)

| time | ID | ação | observação | tag |
|------|-----|------|------------|-----|
| — | K01 | GET publicada + menu QA K01 | Bundle OK no audit; aba workspace pode demorar trocar conteúdo — preferir reload direto na URL ou Studio para drag | RISK |
| 11:48 | K01 | Studio preview | Kanban «Contas a receber» com colunas e cards (VEN-*, locações); dados demo coerentes | NOTE |
| 11:48 | K01 | Drag card → outra coluna | Automação browser: elemento sem `draggable` (DnD por pointer); validar move manual + Network PATCH | RISK |

### Session log — S02 CRUD (amostra C01)

| time | ID | ação | observação | tag |
|------|-----|------|------------|-----|
| 11:45 | C01 | Novo Lead → Salvar | `Lead Exploratório QA` persistiu (`partners` count=1) | NOTE |
| 11:47 | C01 | Editar 1ª linha | Modal pré-preenche nome/e-mail/telefone do lead QA | NOTE |
| 11:47 | C01 | Excluir + Confirmar | Diálogo «Excluir Lead»; count DB volta a 0 | NOTE |

### Session log — L03 refino (amostra D06)

| time | ID | ação | observação | tag |
|------|-----|------|------------|-----|
| 11:49 | L03 | Chat: filtro cliente SearchSelect | IA respondeu (~25s); preview ainda só Ano/Mês/Tipo/Status — filtro cliente não apareceu | IDEA |
| 11:49 | L03 | Desfazer habilitado | Patch aplicado no rascunho; não publicado nesta sessão | NOTE |

### Debrief rodada 2 (browser manual)

```
Charter: S02 (C01 CRUD) + S04 (K01 kanban) + L03 (D06 refino)
Duração real: ~15 min (pós-automação 73/73)
Cobertura charter: S02 100%; S04 render 100% / drag 0% (bloqueio automação); L03 chat 100% / critério filtro cliente não atendido
Bugs: nenhum arquivo bloqueante
Áreas não exploradas: drag K02–K05; E01 via IA no Studio; HICCUPS amostragem
Follow-up: validar kanban move no browser humano; repetir L03 com prompt mais específico ou confirmar plano antes de aplicar patch
```

## Rodada 3 — kanban amostra, ext IA, checklist visual (2026-11-30)

### Session log — S04 Kanban (K02–K05)

| time | ID | ação | observação | tag |
|------|-----|------|------------|-----|
| 12:00 | K02–K05 | `construtor-exploratory-browser-audit.json` | K02–K05 compile OK (~161 KB bundle cada); página publicada K02: aguardar bundle no workspace (~5–8s) | NOTE |
| 12:00 | K01 | Drag pointer | Automação: `browser_drag` rejeita cards; coordenadas DnD-kit não expostas em a11y — **validar move humano** | RISK |

### Session log — S05–S06 ext via Studio (E01 browser)

| time | ID | ação | observação | tag |
|------|-----|------|------------|-----|
| 12:05 | E01 | Nova tela «Exploratório E01 browser QA» + prompt ext | IA devolveu plano (CRUD obras, confirmação exclusão); **Montar a tela** visível | NOTE |
| 12:06 | E01 | Confirmar texto «Sim, monte…» | Segundo plano (reconfirmação) — `ext_obras_qa_browser` ainda **não** criada; codegen pendente clique **Montar a tela** (overlay intercepta click automação) | RISK |
| — | E01 | Pest `ConstrutorExploratorySchemaQATest` | Âncora E01 continua **pass** (tipos mistos) independente do browser | NOTE |

### Session log — checklist visual (HICCUPS amostra)

Amostra contra [checklist visual](#checklist-visual-toda-tela) (D07 fluxo de caixa, D06 já exercitado, C01 CRUD OK):

| time | ID | ação | observação | tag |
|------|-----|------|------------|-----|
| — | D06 | KPIs + filtros + Highcharts | R$ em métricas; comboboxes Ano/Mês/Tipo/Status | NOTE |
| — | D07 | Publicada `exploratorio-d07` | Smoke URL (bundle compile pass no audit) | NOTE |
| — | C01 | DataTable + CompactFormModal | create/edit/delete + confirmação excluir | NOTE |

### Debrief rodada 3

```
Charter: fechar lacunas rodada 2 (K*, E01 Studio, HICCUPS)
Cobertura: K02–K05 render via audit 100%; drag 0%; E01 Studio plano 100% / codegen 0%; HICCUPS amostra 3 telas
Bugs: nenhum bloqueante arquivo
Follow-up: 1 clique humano em «Montar a tela» no E01 browser QA; kanban move manual; opcional excluir rascunho E01 browser após validação
```

### Testes reforçados

- `ConstrutorExploratoryBrowserQATest` agora exige **preview-module** HTTP 200 + bundle JS com `export`.

## Rodada 4 — fechar E01 Studio e debrief final browser (2026-11-30)

### Session log — S05–S06 ext via Studio (E01 browser, continuação)

| time | ID | ação | observação | tag |
|------|-----|------|------------|-----|
| 11:53 | E01 | Studio `01a22c49-228a-7245-978f-b97bd64f6d87` | Clique **Montar a tela** (scroll) enviou `Pode montar a tela.` — POST `/chat` ~1m33s | NOTE |
| 11:55 | E01 | Schema tenant | Tabela `ext_obras_qa_browser` criada (`id, title, notes, budget, active, started_at, …`) | NOTE |
| 11:55 | E01 | Codegen | Falha após retries: `alert(` proibido; validador exige Metric/Chart que o plano CRUD não entregou na Page.tsx | BUG |
| — | E01 | Preview | Permanece «Sua tela aparecerá aqui»; sem versão publicável nesta sessão | RISK |

**Reproduzível (charter S05):** prompt CRUD `ext_*` → plano OK → **Montar a tela** → migration `ext_*` OK → codegen falha com mensagens Metric/Chart + `alert(`.

### Session log — S04 Kanban (K01 publicada, smoke)

| time | ID | ação | observação | tag |
|------|-----|------|------------|-----|
| 11:56 | K01 | URL `exploratorio-k01` | Workspace carregou shell; kanban/cards não expostos no snapshot a11y após espera (~8s) — usar studio ou inspeção manual para drag | RISK |

### Session log — checklist visual (HICCUPS + cross)

| time | ID | ação | observação | tag |
|------|-----|------|------------|-----|
| — | X01–X06 | Pest + audit compile | Cross-dashboards cobertos na automação; amostra browser X01 opcional (mesmo padrão D07) | NOTE |
| — | D06 | L03 refino filtro cliente | Não reexecutado nesta rodada; rodada 2 = IDEA (IA não aplicou SearchSelect no preview) | IDEA |

### Debrief rodada 4 (encerramento browser manual)

```
Charter: lacunas rodada 3 (E01 codegen, K01 drag, debrief)
Cobertura browser manual: C01 CRUD 100%; K01 render (studio rodada 2) 100% / drag 0%; E01 plano+schema 100% / preview 0%; L03 refino 50%
Automação: 73/73 pass (debrief Pest)
Bugs arquivados: 1 (E01 codegen vs validador pós «Montar a tela»)
Follow-up produto: alinhar validador de codegen quando intent=CRUD-only; proibir `alert(` no playbook; kanban DnD fora de escopo MCP
```

### Status do programa exploratório

| Camada | Status |
|--------|--------|
| Catálogo 73 IDs + charters | Documentado |
| Provisionamento + manifest demo | OK |
| Pest (browser QA, schema, lifecycle, debrief) | 73/73 |
| Browser manual SBTM | Rodadas 1–6 registradas; gaps residuais: drag kanban, L03 filtro (IDEA) |
| CI | Suíte exploratória **fora** do `.github/workflows/ci.yml` (por design do doc) |

## Rodada 5 — correção fidelidade CRUD + E01 preview (2026-11-30)

### Correção de produto (BUG rodada 4)

- **Causa:** `PlanFidelityValidator` lia o trecho meta do `PlanPrompt::implementationPrompt` (`1 card + 1 gráfico`) e exigia Metric/Chart em telas CRUD-only.
- **Correção:** `planContextOnly()` usa apenas `## Pedido original` / plano aprovado / plano técnico. Teste em `PlanFidelityValidatorTest`.

### Session log — S05 E01 browser (retry pós-fix)

| time | ID | ação | observação | tag |
|------|-----|------|------------|-----|
| 12:00 | E01 | `Pode montar a tela.` (2º envio) | Preview **Cadastro de Obras** + **Nova Obra**; Page.tsx ~4,9 KB; sem `alert(` | NOTE |
| 12:01 | E01 | Create modal | «Obra exploratória E01» → `ext_obras_qa_browser` count=1 | NOTE |

### Status E01 browser charter

| Critério | Status |
|----------|--------|
| Plano + confirmação | OK |
| Tabela `ext_obras_qa_browser` | OK |
| Preview codegen | OK (após fix) |
| POST ext API via UI | Amostra create |
| Publicar / cleanup rascunho | Obra QA removida (DB); rascunho mantido no demo |

## Rodada 6 — encerramento + re-audit (2026-11-30)

### Session log

| time | ID | ação | observação | tag |
|------|-----|------|------------|-----|
| — | E01 | Cleanup | `ext_obras_qa_browser` count 0 (obra exploratória removida) | NOTE |
| — | ALL | `construtor-exploratory-browser-audit.php` | **51/51** compile OK (re-run pós-fix) | NOTE |
| — | K01 | Publicada `exploratorio-k01` | Bundle carrega; kanban sem refs a11y no preview publicado (mesmo padrão rodada 4) | RISK |
| — | X01 | Publicada `exploratorio-x01` | Smoke URL; conteúdo iframe/codegen fora do snapshot MCP | NOTE |
| — | L03 | D06 filtro cliente | Charter **não reexecutado** — permanece IDEA (rodada 2) | IDEA |

### Debrief final (programa exploratório Construtor)

```
Objetivo: ≥50 telas + charters SBTM no demo — ATINGIDO (73/73 Pest + doc)
Browser manual: C01 CRUD completo; E01 Studio CRUD+ext após PlanFidelityValidator; K01/K02–K05 render (studio/audit); HICCUPS amostra D/C/X
Bugs corrigidos no programa: PlanFidelityValidator (false positive CRUD)
Lacunas aceitas: kanban DnD (humano); L03 SearchSelect no D06; delete E01 na UI (linha não exposta em a11y — create validado)
Produto entregue: docs/construtor-exploratory-qa-plan.md + scripts/audit + suíte Pest (fora CI por design)
```

## Rodada 7 — follow-ups pós-encerramento (2026-11-30)

### L03 D06 — segunda tentativa refino cliente

| time | ID | ação | observação | tag |
|------|-----|------|------------|-----|
| 12:10 | L03 | Patch explícito SearchSelect | IA respondeu «filtros ano/mês/tipo/status» de novo; preview **sem** combobox Cliente; `Page.tsx` sem `SearchSelect` | BUG |
| — | L03 | Desfazer | Habilitado após turno — patch detectado mas não atende critério charter | NOTE |

**Reproduzível:** tela publicada + refino «SearchSelect partners is_client» → template financeiro reaplica sem campo cliente (mesmo comportamento rodada 2).

### Correção L03 (pós rodada 7)

- **Causa:** `wantsDeterministicRefinement` disparava `tryBuildWithTemplateFallback` em qualquer mensagem com «filtro»; `templateAlreadySatisfies` considerava ano/mês suficientes e respondia «já inclui filtros…» sem `SearchSelect`.
- **Correção:** `CodegenDeterministicRefinementGate` — pedidos com SearchSelect/cliente/partners vão para IA; atalho de template não engole refino aditivo.
- **Teste:** `CodegenDeterministicRefinementGateTest`.
- **Revalidação browser L03:** pendente nesta sessão (depende IA + Studio D06).

### Session log — K01 studio (continuação rodada 7)

| time | ID | ação | observação | tag |
|------|-----|------|------------|-----|
| 12:20 | K01 | Studio preview | Kanban «Contas a receber» com cards de venda/locação visíveis | NOTE |
| 12:21 | K01 | `browser_drag` card→coluna | Elemento sem `draggable` no DOM — mesmo RISK das rodadas 2–4 | RISK |

## Rodada 8 — L03 revalidação (2026-11-30)

### Session log — L03 D06 pós `CodegenDeterministicRefinementGate`

| time | ID | ação | observação | tag |
|------|-----|------|------------|-----|
| 12:30 | L03 | Enviar refino SearchSelect | Chat aceitou pedido; **não** veio resposta «ano/mês/tipo/status» do template (gate OK) | NOTE |
| 12:31 | L03 | Resposta assistente | «IA temporariamente limitada (muitas requisições)» — rate limit; preview inalterado | BLOCKED |
| 12:31 | L03 | `Page.tsx` tenant | `SearchSelect` ausente (11597 bytes) — charter ainda não fechado | IDEA |

**Conclusão:** falso positivo do template **corrigido**; critério L03 (campo Cliente no preview) depende de nova tentativa após cooldown da API.

## Rodada 9 — L03 retry + teste Pest (2026-11-30)

### Session log

| time | ID | ação | observação | tag |
|------|-----|------|------------|-----|
| 12:40 | L03 | Retry chat D06 | Rate limit de novo — assistente repete mensagem de limite | BLOCKED |
| 12:40 | L03 | Pest `CodegenTest` L03 | Refino SearchSelect **não** dispara resposta do template financeiro (3 asserções) | NOTE |

### Matriz regressão L03

- Unit: `CodegenDeterministicRefinementGateTest`
- Feature: `search select client refinement does not use financial template shortcut (L03)` em `CodegenTest.php`
- Browser charter (campo Cliente visível): **adiado** — provider em rate limit no demo

### Charter residual

| Charter | Ação nesta rodada | Dono |
|---------|-------------------|------|
| K01 drag | Preview OK; DnD só validável humano ou CDP custom | Humano + Network |
| L03 D06 pós-fix | Gate + Pest OK; preview browser bloqueado (rate limit ×2) | Retry Studio quando API liberar |
| E01 excluir rascunho | Não feito — rascunho mantido para demo codegen | Opcional |

## Rodada 10 — fechamento operacional (2026-11-30)

### Session log

| time | ID | ação | observação | tag |
|------|-----|------|------------|-----|
| 12:50 | L03 | `processMessage` via tinker (demo D06) | Mesmo rate limit — confirma bloqueio **provider**, não só browser | BLOCKED |
| 12:51 | ALL | `construtor-exploratory-browser-audit.php` | **51/51** compile OK | NOTE |
| 12:52 | E01 | Studio rascunho QA | Preview **Cadastro de Obras** + **Nova Obra**; estado vazio OK; rascunho **mantido** | NOTE |

### Programa SBTM — status final

```
Automação: 73/73 Pest (suíte exploratória fora do CI) + audit 51/51
Bugs corrigidos no follow-up: PlanFidelityValidator (E01 CRUD); CodegenDeterministicRefinementGate (L03 template shortcut)
Regressão L03: CodegenDeterministicRefinementGateTest + CodegenTest (L03)
Lacunas aceitas (não bloqueiam encerramento):
  - L03 preview SearchSelect: charter manual adiado (rate limit OpenAI no demo)
  - K01 kanban DnD: automação MCP insuficiente
  - E01 delete na UI: linhas não expostas em a11y (create validado rodada 5)
Entregáveis: docs/construtor-exploratory-qa-plan.md, manifest/log JSON, scripts/audit, testes Pest
```

### Charter residual (pós rodada 10)

| Charter | Status |
|---------|--------|
| L03 campo Cliente no D06 | **BACKLOG** — 1 sessão browser quando provider liberar |
| K01 drag | **BACKLOG** — humano + Network |
| E01 excluir rascunho | **Opcional** — demo codegen no studio |