# Auditoria UX Senior — Gestão Hub (triagem viva)

**Ambiente:** `http://demo.localhost` · `admin@gestaohub.test` / `password`  
**Atualizado:** 2026-09-08 (cockpit drill-downs Financeiro/O.S./Atendimentos R141)

## UX-W8 — Contexto + seções nomeadas (2026-12-13) — substitui o "Modo avançado" da W7

| Entrega | Status | Observação |
|---------|--------|------------|
| `FormAdvancedSection` removido; nenhuma tela usa "Modo avançado" (guarda em `UxSeniorPlanTest`) | ✅ | ~20 forms migrados |
| `FormContextBar` (filial/depósito/tabela como chips no topo, create e edit) | ✅ | Venda, orçamento, compra, O.S., locação, envio, cotação de compra, chamado, NF, título |
| `FormDetailSection` com resumo, auto-abertura em erro e estado persistido | ✅ | Pagamento, Entrega, Comercial, Classificação, Observações… |
| Ordem cronológica (filial → cliente → vendedor → itens → pagamento → entrega) | ✅ | Teste de ordem em `UxSeniorPlanTest` |
| Mesmo layout no create e no edit (`CommercialDocumentForm`, `ServiceOrderForm`) | ✅ | 1 árvore de JSX |

> Linhas abaixo que citam “Modo avançado” são histórico das rodadas anteriores à W8.

## UX-W7 — Inferência e modo avançado (2026-09-07)

| Entrega | Status | Evidência browser |
|---------|--------|-------------------|
| `FormAdvancedSection` + rótulo **Modo avançado** em forms migrados | ✅ | Cotação, envio, serviço, tabela preço, CR — seção colapsada no 1º paint |
| `hideWhenSingleOption` em CDF, envios, tickets, títulos (tipo por rota) | ✅ | Envio: filial/depósito inferidos (4 campos visíveis) |
| Summary chips: cotações, envios, docs fiscais | ✅ | Envios (contagem); fiscal (R$); cotações vazio → chips ocultos (ok) |
| Picker NF manual → doc comercial | ✅ | Novo doc: só picker "Documento comercial" + Continuar |
| Create essencial: cotação compra, serviço, tabela preço | ✅ | Cotação **3**; serviço **1**; tabela **3** campos visíveis |
| Show locação: hero = próxima ação; ciclos faturamento colapsados | ✅ | Locação: hero **Enviar**; Faturamento: clique **Ciclo 1** → modal ciclo + **Faturar** (demo 1 ciclo → seção "Outros ciclos" oculta) |

### Bugs corrigidos na triagem (2026-09-07)

| Bug | Rota | Fix |
|-----|------|-----|
| `Relação desconhecida: supplier` | `/operation/purchase-quotes` Novo | `relationKey="supplierPartner"` |
| `Unknown column 'total'` em envios | `/operation/shipments` | `CommercialDocumentSummaryService` — `sumColumn: null` para Shipment |
| Clique na coluna Locação abria show da locação (esperado); ciclo sem link primário | `/fiscal/billing` listagem | **Ciclo** virou `ListRecordLink` → `openCycleShow`; LOC permanece link secundário |
| Show fiscal: CTA **"Ver compra"** para venda/locação | `/fiscal/documents` show | `openCommercialDocument` + `commercialDocumentActionLabel` (UX-014) — rodadas 11–13 |
| Kanban contratos → error boundary (`actions.length` em `null`) | `/fiscal/contracts` | `KanbanCard`/`KanbanBoard` — normalizar `cardActions` ausente (UX-015) — rodada 16 |
| Finalize PDV → **500 Ignition** (*Saldo insuficiente*) | `/platform/pdv` | `PdvController` captura `InvalidArgumentException` → `back()->withErrors(['sale'])`; `TerminalPanel` exibe mensagem (UX-016) — rodada 19 |
| Transferência estoque saldo insuficiente → **500 Ignition** | `/stock/transfers` | `StockController` captura `InvalidArgumentException` → `back()->withErrors(['transfer'])`; `StockTransferForm` exibe `FormAlert` (UX-017) — rodada 23 |
| Vistoria com retorno → **500** (*table returns* / *column return_id*) | `/operation/inspections` | `StoreInspectionRequest`/`UpdateInspectionRequest`: `exists:operational_movements` + filtro tipo `return`; model `Inspection` mapeia `return_id` → `movement_id` no `saving` (UX-018) — rodada 23 |

Colunas F1+ (pós-fix): **Campos 1º paint** = contagem browser no create (inputs/combobox visíveis, modo avançado fechado); **Inferência** = filial/depósito/tabela ocultos quando únicos + defaults silenciosos.

## Como usar (agentes)

1. Ler achado UX-xxx e **Onda** associada  
2. Implementar só a onda solicitada; marcar `Status impl` no catálogo  
3. Após fix: retestar rota no browser (triagem mínima: list + novo + show)  
4. Não fechar UX como resolvido sem evidência browser

**Triagem ≠ matriz completa.** Rodadas 1–141 documentadas. Pendente: drag Kanban (gap produto — cards sem DnD), títulos manuais de auditoria restantes no CP (*Audit R27/R34/R59/R88 dup/R25*)

---

## Lições — o que NÃO é UX Senior

| Anti-padrão | Exemplo corrigido (2026-09-07 v2) |
|-------------|-------------------------------------|
| Duplicar controles na mesma tela | CR e billing tinham chips de preset **e** cards de resumo — removidos os presets; ficou **só** os cards |
| Marcar ✅ sem reduzir campos | Locação create: antes ~14 campos visíveis; agora **3** (cliente + início + fim) + produtos; resto em "Operação e cadastro" colapsado |
| Fix de copy/label sem olhar fluxo | Chip "Pagos" em payable estava certo no componente errado (presets duplicados) |

**Critério para marcar Impl ✅:** usuário completa a tarefa principal com menos decisões e sem regredir telas que já eram referência (ex.: CR).

---

## Regra na parede

> O usuário não deveria precisar entender como o ERP funciona para trabalhar nele. O ERP é que precisa entender como o usuário trabalha.

---

## Catálogo UX → Ondas

| ID | Sev. | Achado | Onda | Triagem | Impl |
|----|------|--------|------|---------|------|
| UX-001 | **P0** | `/settings/chart-of-accounts` — error boundary "Não foi possível abrir esta tela" | **0** | ✅ | ✅ |
| UX-002 | **P0** | Chip **"Recebidos"** em Contas a **pagar** (deveria ser Pagos) | **0** | ✅ | ✅ |
| UX-003 | **P1** | `/fiscal/billing` — toggle Tabela/Kanban não alterna view (fica Calendário) | **0** | ✅ | ✅ |
| UX-004 | **P1** | Retorno locação: combobox vazio vs devolução venda com picker tabular | **B** | ✅ | ✅ |
| UX-005 | **P1** | Locação create: Situação + Faturamento expandidos antes do 1º produto (~14 campos) | **C** | ✅ | ✅ v2 |
| UX-006 | **P1** | Parceiro: mesmo form denso + 8 papéis em todas as rotas `/partners/*` | **D** | ✅ | ✅ |
| UX-007 | **P1** | O.S. create ~19 campos 1º paint; copy "Salve o **orçamento**…" em Anexos | **D** | ✅ | ✅ |
| UX-008 | **P2** | Cockpit aba Geral: 8 KPIs + 12 gráficos — BI, não "próxima ação" | **E** | ✅ | ✅ |
| UX-009 | **P2** | Disponibilidade/calendário: sem CTA Locar/Reservar ao ver conflito | **C** | ✅ | ✅ |
| UX-010 | **P2** | Workspace: 9+ abas, scroll horizontal, Cockpit some | **E** | ✅ | ✅ |
| UX-011 | **P2** | Venda: copy "validade desta proposta"; sem coluna Cliente na lista | **C** | ✅ | ✅ |
| UX-012 | **P2** | Movimentações estoque: log sem drill-down ao clicar linha | **E** | ✅ | ✅ |
| UX-013 | **P2** | DRE menu Financeiro → redirect report-hub | **E** | ✅ | ✅ |
| UX-014 | **P2** | Show fiscal: CTA **"Ver compra {nº}"** para locação (LOC-*) e venda (VEN-*) | **5** | ✅ | ✅ |
| UX-015 | **P1** | `/fiscal/contracts` — toggle **Kanban** (ou URL `?view=kanban`) → error boundary | **0** | ✅ | ✅ |
| UX-016 | **P1** | PDV finalize → **500 Ignition** em erro de estoque (deveria toast inline) | **0** | ✅ | ✅ |
| UX-017 | **P1** | Transferência estoque saldo insuficiente → **500 Ignition** | **0** | ✅ | ✅ |
| UX-018 | **P1** | Vistoria submit com retorno → **500** (validação `returns` / coluna inexistente) | **0** | ✅ | ✅ |
| UX-019 | **P2** | CP bulk estorno → toast **"Recebimentos estornados."** (deveria ser pagamentos) | **5** | ✅ | ✅ R127 |
| UX-020 | **P2** | CP **Cancelar título** manual após baixa (mesmo estornada): ação visível, modal confirma, título permanece em aberto (`CancellationGuardRegistry`: *baixas financeiras*) | **5** | ✅ | ✅ R128 |
| UX-021 | **P1** | `/settings/general` aba **Notificações** — stub: só copy *Alertas in-app e e-mail por evento.* (0 switches/inputs) | **6** | ✅ R73 · R102 · R114 · R117 · R120 | ✅ R125 |
| UX-022 | **P1** | `/settings/general` aba **SMTP** — só Host/Porta/Usuário; sem senha, criptografia, teste nem **Salvar** | **6** | ✅ R73 · R102 · R114 · R117 · R120 | ✅ R125 |
| UX-023 | **P2** | Disponibilidade calendário: célula dia ≠ chips do painel — R109/R113/R117: dia **8/09** célula *12 livres / 3 indisp. / 5 em risco* vs painel *12 / 0 compromisso / **2** indisp. / **6** em risco*; R120 painel segue **12 / 0 / 2 / 6** | **C** | ✅ R75 · R109 · R113 · R117 · R120 | ✅ R129 |
| UX-024 | **P3** | Natureza create: CTA picker grupo tributário **"Novo tributação"** (gênero errado — deveria *Nova*) — R103/R111/R114/R117/R121: botão `Novo tributação` no create | **6** | ✅ R76 · R103 · R111 · R114 · R117 · R121 | ✅ R125 |
| UX-025 | **P1** | Hub: `_record` **inválido** → modal *Relatório* + *Carregando dados...* hang infinito ✅ R91. **Abrir** válido carrega: Auditoria/DRE (R91) + **Contas a pagar** R93 (**REGISTROS 7** / R$1.648 / pago R$350) ✅ — hang histórico R79 parece id/`_record` inválido, não Abrir genérico | **6** | ✅ R79 · nuance R80/R91/R93 | ✅ R129 |
| UX-026 | **P2** | Hub: KPI da categoria ≠ total do relatório aberto — **O.S.** **24**/ativas **19** vs `os.ordens` **3**; **Vendas** *Total vendido* **R$ 1.341** vs `vendas.vendas` **R$ 1.093**; **Auditoria** *Eventos* **266** vs modal *REGISTROS 20* (R91) / antes *200* (possível cap) | **6** | ✅ R82 · +R83 · R91 | ✅ R130 |
| UX-027 | **P3** | Devoluções bulk: confirm *"Excluir 2 devoluçãos?"* — pluralização errada (deveria *devoluções*) | **6** | ✅ R86 · R106 · R111 · R115 · R118 | ✅ R127 |
| UX-028 | **P2** | CR **Duplicar título** a partir de *Abertura de caixa*: overlay abre com **Parceiro vazio** (obrigatório reescolher) — origem sem parceiro não é pré-preenchida nem bloqueada | **5** | ✅ R87 | ✅ R128 |
| UX-029 | **P3** | Fluxo de caixa: no modo **Realizado**, chips secundários continuam *"Entradas/Saídas provisionadas"* (dados mudam; rótulos não) — R102: Provisionado **26** → Realizado **15**, chips ainda *provisionadas*; R112/R115/R117: Realizado **1–15 de 15**; R120 botão **Realizado** ativo e labels seguem *provisionadas* | **5** | ✅ R88 · R102 · R112 · R115 · R117 · R120 | ✅ R125 |
| UX-030 | **P2** | `/fiscal/billing`: chips *A gerar hoje/mês/A vencer/Faturados/Bloqueados* todos **R$ 0,00 (0)** enquanto Kanban/listagem mostram **3** ciclos *Pendente* **R$ 2.015** — R112/R115/R117: chips zerados também na **listagem** (não só calendário); R120 lista segue **1–3 de 3** | **6** | ✅ R89 · R102 · R106 · R112 · R115 · R117 · R120 | ✅ R125 |
| UX-031 | **P2** | Full GET `/cockpit/drilldown/{scope}` válido: prop `drilldown` chega (ex. *vencidos* 6 rows) mas **modal não abre** (`drilldownOpen` só via Shift+click / sem `listRoute`); clique normal/**Abrir lista** → listagem ✅; **Shift+click** widget → modal *Contas a receber — vencidos* 6/6 ✅ (R90); scopes inválidos → **404** | **E** | ✅ R89–90 | ✅ R129 |
| UX-032 | **P2** | `/settings/general` aba **Domínio próprio** — stub: só campo placeholder `erp.suaempresa.com.br` + copy *Domínio personalizado*; sem **Salvar**, DNS/status nem validação (mesma família UX-021/022) | **6** | ✅ R91 · R102 · R110 · R115 · R118 · R120 | ✅ R125 (indisponível explícito) |
| UX-033 | **P1** | CP **Novo título** (`/financial/titles/payable`): `createFormProps(type: Payable)` resolve tipo mas **não grava em `defaults.type`** (só no fluxo Duplicar) → form default `receivable`; R102/R111/R113/R116/R118/R120: Modo avançado **Tipo = Conta a receber** na rota payable | **5** | ✅ R92 · R102 · R111 · R113 · R116 · R118 · R120 | ✅ R125 |
| UX-034 | **P2** | Orçamento show: CTA **Converter** exige **Depósito *** e **Forma de pagamento *** (modal “Converter orçamento”); campos ausentes no create essencial; demo ORC-25 draft R$890 Civil Delta | **C** | ✅ R94 · R110 · R116 | ✅ R125 · R126 |
| UX-035 | **P2** | Compra create (`/operation/purchases`): **duas** seções **"Modo avançado"** no 1º paint — (1) *Data de emissão e situação inicial* no topo + (2) *Opcionais e padrões (filial, canal, vendedor)* em Dados gerais; copy confusa / duplicação de padrão W7 | **W4** | ✅ R95 · R111 · R114 · R117 · R120 | ✅ R125 |
| UX-036 | **P1** | O.S. create (`/operation/service-orders`): matriz/W3 marca **4** campos; browser R96 **~17** / R103 **~23** / R113/R116/R119 denso (Cliente + Situação/Entrada/Prioridade/Centro + origem + equipamento + técnicos + itens + transporte/pagamento…) — Modo avançado só filial/canal/vendedor | **D/W3** | ✅ R96 · R103 · R113 · R116 · R119 | ✅ R125 |
| UX-037 | **P1** | `PartnerForm` create denso vs meta W1 ≤6 / matriz **4**: **clients** ~15 (R101/R110/R114/R116/R119), **carriers** ~14, **suppliers** ~14, **representatives** ~13, **leads** ~12, **employees** ~12 — contato + **Endereço principal** no 1º paint; Modo avançado só classificação/papéis | **D/W1** | ✅ R98–101 · R110 · R114 · R116 · R119 | ✅ R125 |
| UX-038 | **P2** | Formas de pagamento create (`/settings/payment-methods`): **~13** campos no 1º paint (Nome/Tipo/Disponível/Conta/parcelas/taxas/multa/mora/confirmação/PDV/boleto) **sem** Modo avançado — create denso settings | **6** | ✅ R100 · R111 · R114 · R117 · R120 | ✅ R125 |
| UX-039 | **P3** | Mesma rota `settings.financial-accounts.index`: sidebar **Cadastros → Contas bancárias** vs **Configurações → Contas financeiras** (e aba/workspace *Contas financeiras*) — nomenclatura inconsistente | **0/6** | ✅ R101 · R111 · R112 · R116 · R119 | ✅ R125 |
| UX-040 | **P3** | Situações create (`/settings/statuses`): **~10** campos no 1º paint (Módulo/Cor/Chave/Rótulo/Ordem + 5 switches) **sem** Modo avançado — admin denso (família UX-038, aceitável para domain status) | **0** | ✅ R103 · R111 · R115 · R118 · R121 | ✅ R125 |
| UX-041 | **P3** | `/fiscal/interstate-rates`: sidebar Cadastros Fiscal = **ICMS interestadual**; aba workspace (`routeTabs`) = **Alíquotas ICMS**; título documento alterna entre **Alíquotas ICMS** e **Alíquotas interestaduais** (R121) — nomenclatura dupla/tripla (família UX-039) | **0/6** | ✅ R104 · R111 · R115 · R118 · R121 | ✅ R125 |
| UX-042 | **P2** | `/platform/tenants` **Nova empresa**: **~18** campos no 1º paint (Identificador + PF/PJ + endereço completo + 1º admin) **sem** Modo avançado — provisionamento denso (plataforma; família UX-037/038) | **6** | ✅ R105 · R112 · R116 · R119 · R121 | ✅ R125 |

---

## F0 — Shell

| Rota | List | Novo | Show | Atrito | Notas | Onda |
|------|------|------|------|--------|-------|------|
| `/cockpit` | ✅ | N/A | N/A | 2 | Prioridades do dia + KPIs; gráficos colapsados (14); widgets financeiros batem CP/CR; abas **Comercial** (Orçamentos 25, Propostas 0, Negociações 0), **Financeiro** (8 chips CR/CP), **Operação** (Envios/Retornos/Vistorias 1), **Locações** (Ativas 3, Vencendo 1, Parcialmente enviadas/retornadas 5), **Vendas** (hoje R$ 362/2, mês R$ 593/8, Pendentes aprovação 0, Devoluções 1), **Estoque** (Saldo zerado 1, Com reserva 0, Movimentações 7d 40), **Fiscal** (NF pendente 11, Ciclos a faturar 3, Vencendo no mês 0), **Atendimentos** (Chamados abertos 6, SLA em risco 0, Aguardando encerramento 0), **O.S.** (Sem prazo 3), **Compras** (Cotações abertas 0, Pedidos 5); drill-down JS **Orçamentos abertos → quotations chips Em aberto 24 + Pendente 1 = 25 ✅**, **Propostas 0** e **Negociações pendentes 0 → `/commercial/proposals` / `/commercial/negotiations` **0–0 de 0** ✅ R134**, **Vendas hoje → sales 1–2/2 chip Aprovada R$ 362 (2) ✅**, **Vendas no mês → sales 1–8/8 chip Aprovada R$ 593 (8) ✅**, **Pendentes aprovação 0 → sales 0–0/0 empty ✅**, **Devoluções → returns Kanban Aprovada 1 DEV-1 ✅**, **Receber a vencer → CR 1–1/1 chip A vencer R$ 1.050 (1) ✅**, **Recebidos → CR 1–4/4 chip Recebidos R$ 516 (4) ✅**, **Pagos → CP 1–1/1 chip Pagos R$ 350 (1) ✅**, **Pagar a vencer 0 → CP 0–0/0 empty ✅**, **Com reserva 0 → /stock 1–16/16 (sem filtro) ⚠️**, **Cotações abertas 0 → purchase-quotes 0–0/0 empty ✅**, **Vencendo no mês 0 → fiscal/billing calendário Set/2026 ✅**, **Parceiros → clients 1–20/40**, **Produtos → products 1–20/31**, **Envios → shipments 1–1**, **Retornos → rental-returns 1–1**, **Vistorias → inspections 1–1**, **Locações ativas → rentals chip Ativo 1–3/3**, **Vencendo 7d → rentals 1–10/25 (sem filtro end_date) ⚠️**, **Parcialmente enviadas/retornadas → rentals 1–5/5 ✅**, **Chamados → tickets 1–6/6**, **SLA em risco 0** e **Aguardando encerramento 0 → tickets 1–6/6 (sem filtro) ⚠️**, **NF pendente → fiscal/documents chip Rascunho 11**, **Ciclos a faturar → fiscal/billing Set/2026**, **Saldo zerado → /stock 1–16/16 (sem filtro)**, **Pedidos compra → purchases Kanban Em aberto 5**, **Movimentações 7d → stock/movements 1–20/40**, **Sem prazo O.S. → service-orders 1–3/3**; **Abrir lista** Prioridades **Receber vencidos → CR 1–6/6**, **Receber hoje → CR 1–2/2 chip Vencem hoje R$ 112**, **Pagar hoje → CP 1–3/3 chip Vencem hoje R$ 750**, **Receber 7d 0 → CR 1–1/1 chip Vencem hoje (≠ KPI 0) ⚠️**, **Pagar 7d 0 → CP 0–0/0 empty ✅** — rodadas 47–53 | E |
| `/profile` | ✅ | N/A | ✅ | 1 | **2** dados | 4 seções: Dados (nome+e-mail), Tokens API, Senha (3 campos), Excluir conta — rodada 22 | — |
| `/login` | ✅ | N/A | N/A | 1 | **2** campos; *Esqueci minha senha*, *Manter conectado*, *Mostrar senha*; credenciais demo → `/cockpit` — rodada 24 | — |
| `/forgot-password` | ✅ | N/A | N/A | 1 | **1** campo; submit `admin@gestaohub.test` → banner verde *Enviamos seu link…*; *← Voltar ao login* — rodada 24 | — |

**Shell transversal:** Cockpit fixo à esquerda da barra de abas; demais abas com scroll — UX-010 ✅.

---

## F1 — Cadastros (triagem 2026-09-07)

| Rota | List | Novo | Edit/Show | Atrito | Campos 1º paint | Notas | Onda |
|------|------|------|-----------|--------|-----------------|-------|------|
| `/partners/leads` | ✅ | ✅ | ✅ | 2 | **~6** | R125: Tipo/doc/nome + E-mail/Tel · Endereço em Modo avançado; **1–10 de 25**; inline **Tornar cliente** + Export CSV | D |
| `/partners/clients` | ✅ | ✅ | ✅ | 2 | **~6** | R125: Tipo/CNPJ/Razão + E-mail/Tel · Endereço/WhatsApp/Tel2 em Modo avançado; **1–20 de 40** + Export CSV | D |
| `/partners/suppliers` | ✅ | ✅ | ✅ | 2 | **~6** | R125: essencial enxuto · Endereço em avançado; **1–10 de 25** + Export CSV | D |
| `/partners/carriers` | ✅ | ✅ | ✅ | 2 | **~6** | R125: essencial enxuto · Endereço em avançado; **1–20 de 20** | D |
| `/partners/employees` | ✅ | ✅ | ✅ | 2 | **~6** | R125: CPF* + Nome* + contato · Endereço em avançado; **1–20 de 20** + Export CSV | D |
| `/partners/representatives` | ✅ | ✅ | ✅ | 2 | **~6** | R125: essencial enxuto · CEP/endereço em avançado; **1–20 de 20** + Export CSV | D |
| `/partners/guarantors` | ❌ 404 | — | — | — | — | **Removido R68** (controllers+rotas+`partnerRoles`); R67 ainda OK | — |
| `/partners/owners` | ❌ 404 | — | — | — | — | **Removido R68** (idem); R67 ainda OK | — |
| `/products` | ✅ | ✅ | ✅ | 1 | **3** | Nome* + Grupo/Categoria + SKU visíveis; Modo avançado colapsado; **1–20 de 31** (2 págs) + Export CSV — rodada 38 | D |
| `/services` | ✅ | ✅ | ✅ | 1 | **1** | Nome essencial; unidade no avançado — browser 2026-09-07 | — |
| `/branches` | ✅ | ✅ | ✅ | 2 | **2** | W2: CNPJ + Razão social + switches Matriz/Ativa; Modo avançado (contatos/endereço/fiscal); 5 filiais demo — rodada 24 | D |
| `/settings/warehouses` | ✅ | ✅ | ✅ edit | 1 | **3** | Filial default Campinas + Código + Nome; 5 regs; bulk **Excluir selecionados + Limpar** (2 linhas) — rodada 25 | — |
| `/settings/chart-of-accounts` | ✅ | ✅ | ✅ | 1 | UX-001 corrigido | 0 |
| `/settings/cost-centers` | ✅ | ✅ | ✅ edit | 1 | **2** | Código* + Nome*; **1–4 de 4**; inline **Editar** (sem bulk); busca por código/nome — rodada 45 | 0 |
| `/settings/payment-methods` | ✅ | ✅ | ✅ edit | 1 | **~12** | Nome, Tipo, Disponível em, Conta padrão, parcelas, taxas, switches PDV/Boleto; 6 formas — rodada 25 | 0 |
| `/settings/statuses` | ✅ | ✅ | ✅ edit | 2 | **~5+5** | 97 situações; chips por módulo; pag. 1–10/97; create Módulo/Cor/Chave/Rótulo/Ordem + 5 switches comportamento — rodada 25 | 0 |
| `/settings/general` | ✅ | N/A | ✅ | 1 | **2** + logo | 7 abas módulo (Dados gerais, Numerações…); TZ **America/Sao_Paulo** persiste após reload — rodada 23 | 0 |
| `/settings/users` | ✅ | ✅ | ✅ | 1 | **4** | Nome, E-mail, Senha, Perfil (operator); 2 regs; inline Editar/Excluir — rodada 24 | 0 |

**Settings / fiscal aux** (triagem 2026-09-07 rodada 3):

| Rota | List | Novo | Campos 1º paint | Notas |
|------|------|------|-----------------|-------|
| `/settings/custom-fields` | ✅ | ✅ | **7** | Empty **Nenhum campo extra** + CTA **Novo campo** (demo sem defs); create: módulo (radio grid) + nome/tipo — rodada 46 reteste | 
| `/fiscal/tax-groups` | ✅ | ✅ inline | **1** | **1–3 de 3**; **Editar** / clique nome → modal **fullscreen** com abas Dados/ICMS/IPI/PIS/COFINS/IBS/CBS/Estados (*Tributação padrão* prefilled); bulk seleção; GET `/create` → **405** — rodadas 41+46 |
| `/fiscal/ncms` | ✅ | ✅ inline | N/A | **~2** create | **0–0 de 0** empty; CTA **Sincronizar NCMs** + **Novo NCM** — rodada 41 |
| `/fiscal/operation-natures` | ✅ | ✅ inline | ✅ edit | **~5** create | **1–5 de 5**; modal **Nova natureza**: Nome*, Grupo tributário, Padrão, Direção, CFOP interno + seção CFOP — rodada 42 |
| `/fiscal/interstate-rates` | ✅ | ✅ inline | ✅ edit | **4** create | **1–10 de 15** (2 págs); **Sincronizar catálogo** + **Nova alíquota**; modal: UF origem*, UF destino*, Alíquota (%)*, switch Ativo — rodada 42 |
| `/fiscal/contract-templates` | ✅ | ✅ inline | ✅ edit | **3** create | **1–3 de 3** (Contrato Locação Padrão/Residencial/Obra); modal **Novo modelo**: Nome*, Tipo (Locação default), Conteúdo (textarea) — rodada 43 |
| `/settings/contact-types` | ✅ | ✅ | ✅ | **1** | Nome; bulk **Excluir selecionados**; 5 regs demo — browser rodada 6 |
| `/settings/partner-origins` | ✅ | ✅ | **1*** | **1–10 de 10**; bulk **Excluir selecionados**; inline Editar/Excluir — rodadas 6+46 |
| `/settings/address-types` | ✅ | ✅ | ✅ | **2** | Nome + switch Tipo principal; 5 regs; inline Editar/Excluir — rodada 22 |
| `/settings/form-required-fields` | ✅ | N/A | ✅ | — | Abas módulo (Parceiros, Produtos, Comercial…); toggles por campo + **Salvar** — rodada 22 |
| `/settings/partner-classifications` | ✅ | ✅ | ✅ | **1** | Nome; bulk **Editar/Excluir** inline; 11 regs — rodada 23 |
| `/settings/sales-channels` | ✅ | ✅ | ✅ | **1** | Nome; bulk inline; 9 regs — rodada 23 |
| `/settings/pdv-registers` | ✅ | ✅ | ✅ | **~5** | Nome, Código, Filial, Conta caixa, Ativo; 2 regs (CX01…) — rodada 23 |
| `/settings/pdv-scales` | ✅ | ✅ | N/A | **~4** | Nome, Modelo, Protocolo (stub), Ativo; empty — rodada 23 |
| `/settings/pdv-settings` | ✅ | N/A | ✅ | **~10+** | Abas Financeiro/Balcão/Impressão; 8 planos de contas + centro de custo + switch abertura caixa + **Salvar** — rodada 23 |
| `/settings/sla-policies` | ✅ | ✅ | ✅ | **~12** | Nome + 3 switches + 8 spinbuttons metas por prioridade; 2 regs — rodada 23 |
| `/settings/financial-accounts` | ✅ | ✅ | ✅ | **~8** | Nome, Tipo, dados bancários, switch CNAB; 3 regs; sidebar Cadastros e Config **Contas financeiras** unificado (UX-039 ✅ R125) — R23/R101 |
| `/settings/print-layouts` | ✅ | ✅ | ✅ designer | **~5** | Nome, Tipo doc, Papel, Orientação, switches Ativo/Padrão; 14 regs (pag. 1–10); inline Designer/Duplicar/Restaurar/Editar/Excluir; CTA *Criar e abrir designer* — rodada 24 |

Demais auxiliares menores: padrão CRUD admin ~1–2 campos create, atrito ~1–2 esperado.

**Referências positivas para agentes copiarem:** `/services`, `/settings/warehouses`, `/financial/titles/receivable` (F5).

---

## F2 — Comercial

| Rota | List | Novo | Show | Atrito | Campos 1º paint | Notas | Onda |
|------|------|------|------|--------|-----------------|-------|------|
| `/commercial/quotations` | ✅ | ✅ | ✅ | 2 | **1** (+ Modo avançado + **Operação comercial**) | **1–10 de 25**; chips **Em aberto R$ 8.313 (24)**, **Pendente R$ 350 (1)**; create overlay **Cliente*** + **Operação comercial** (depósito/pagamento) + Modo avançado — W3/R126 ✅; quirk Kanban **Novo orçamento** alterna view — rodada 41 | C |
| `/commercial/rentals` | ✅ | ✅ | ✅ | 3 | **6** | **1–10 de 25**; chip **Ativo R$ 2.015 (3)** filtra **1–3 de 3** (LOC-2, LOC-3, LOC-2026-001) — bate cockpit **Locações ativas 3** ✅ — rodada 37; show hero **Enviar** — LOC-DEMO-PARTIALLY_SHIPPED-05, rodada 7 | B+C |
| `/operation/sales` | ✅ | ✅ | ✅ | 2 | **2** | **1–11 de 11**; chip **Aprovada R$ 991 (11)**; coluna **Cliente** nos cards Kanban (UX-011 ✅); create **Data emissão** + **Cliente*** + Modo avançado colapsado; show **VEN-11** · AO CONSUMIDOR R$ 350 · chip **Financeiro lançado** · hero **Concluído/Cancelado** + **Gerar devolução** — rodada 46 | C |
| `/availability` | ✅ | N/A | N/A | 1 | filtros + período locação | **1–20 de 31**; período consultado 07–20/09/2026; modal **Período da locação** → coluna **Locar** + CTA **Nova locação neste período**; clique **Locar** (Betoneira 400L) → aba Locações + overlay create prefilled — UX-009 ✅ (requer `rent_start`/`rent_end`) — rodada 41 | C |
| `/availability/calendar` | ✅ | N/A | ✅ | 1 | painel dia | Toggle **Ver calendário** ✅; dia **7/09** → painel **20 produtos**; chips **12 livres**, **2 indisponíveis**, **6 em risco**; CTA Locar no painel só com período de locação aplicado — rodada 41 | C |
| `/commercial/price-tables` | ✅ | ✅ | ✅ edit | 1 | **3** create | Edit/show: grid **50 SKUs** + busca + Importar CSV — browser 2026-09-07 | C |

---

## F3 — Operação

| Rota | List | Novo | Show | Atrito | Campos 1º paint | Inferência | Notas | Onda |
|------|------|------|------|--------|-----------------|------------|-------|------|
| `/operation/returns` | ✅ | ✅ picker+form | ✅ show | 1 | **picker 2** + form ~6 | — | **0–0 de 0** pós-R131 bulk delete DEV-1+DEV-2 ✅; confirm *Excluir 2 devoluções?* (UX-027 ✅ R127) | — |
| `/operation/rental-returns` | ✅ | ✅ picker+form | ✅ show | 1 | picker vazio demo | — | **1–1 de 1** · **LOC-ROM-DEMO-001**; **Novo retorno** overlay picker **Nenhuma locação com itens em posse** (seed demo sem locação em posse para novo retorno) — rodada 41 | B |
| `/operation/shipments` | ✅ | ✅ | ✅ Detalhe | 2 | **4** | filial/depósito | Chips contagem (sem R$); **1–1 de 1** chip **Enviado 1** (*LOC-ROM-DEMO-001*) — bate cockpit **Envios abertos 1** ✅ — rodada 37 | B |
| `/operation/service-orders` | ✅ | ✅ | ✅ | 2 | **4** | 3 O.S. demo; bulk **Cancelar selecionados**; show OS-1: seções scroll + hero transições/NFS-e; linha: Detalhe, Imprimir, Emitir NFS-e, Editar, Mais ações — rodadas 12–13 | D |
| `/operation/inspections` | ✅ | ✅ | ✅ show+edit | 1 | **~4** | — | **Detalhe** overlay *Vistoria · BET-400-001*; **Editar** prefilled (retorno, bem, data, situação, laudo); fix UX-018 — rodadas 23–24 | B |
| `/operation/purchases` | ✅ | ✅ | ✅ | 2 | **8** | **1–5 de 5**; chips **Em aberto R$ 400 (4)** + **Em andamento R$ 100 (1)**; Kanban **Confirmada 0** (PC-1 voltou a *pending* pós-R13); create overlay **Nova compra** · próximo **PC-6** · fornecedor default + 1 item — rodada 45; show abas + NF-e — rodadas 13–17 | D |
| `/operation/purchase-quotes` | ✅ | ✅ | N/A | 1 | **3** | filial default | Fornecedor+item; modo avançado colapsado — browser 2026-09-07 | D |
| `/operation/tickets` | ✅ | ✅ | ✅ | 1 | **4** | **1–6 de 6**; chips SLA **Abertos 6** (Aguardando/Em risco/Violados 0); create **Filial***, **Cliente***, **Assunto***, **Descrição** + Modo avançado; Kanban coluna **Aberto 6** (cards CH-1…CH-6 · Silva Locações · badge *Em risco* no card); show **CH-6** · *Betoneira parou na obra* · hero **Iniciar atendimento** / **Gerar ordem de serviço** · SLA 1ª resposta/resolução — rodada 46 | — |
| `/operation/commitments` | ✅ | N/A | ✅ | 1 | — | — | **1–10 de 24**; chip **Dependentes de retorno 1** → **LOC-OP012**; show LOC-2026-001 — rodada 42–43 |
| `/stock` | ✅ | ✅ Ajuste | ✅ | 1 | — | — | 14 SKUs | — |
| `/stock/movements` | ✅ | N/A | ✅ painel | 1 | — | — | Clique linha → painel **Movimentação — {produto}** + **Ver origem**; **1–20 de 40** bate cockpit KPI 40 — rodada 50; UX-012 ✅ | E |
| `/stock/transfers` | ✅ | ✅ | N/A | 1 | **~5** | — | Submit **BET-400** qty 1 Principal→Guarulhos → toast *Transferência registrada*; listagem 1 reg; saldo insuficiente → erro inline (UX-017) — rodada 23 | — |

---

## F4 — Fiscal

| Rota | List | Novo | Show | Atrito | Campos 1º paint | Notas | Onda |
|------|------|------|------|--------|-----------------|-------|------|
| `/fiscal/documents` | ✅ | ✅ | ✅ | 1 | **picker 1** | **1–20 de 21**; chips **Rascunho R$ 5.150 (11)**, **Emitida R$ 3.150 (3)**, **Autorizado R$ 2.383,90 (7)**; Importar XML + Novo documento; show **ModuleTabsShell**; NF-e → **Imprimir DANFE** + **Ver venda** (UX-014 ✅) — rodadas 11–13+46 | 5 |
| `/fiscal/billing` | ✅ | N/A | ✅ ciclo | 2 | — | Ciclo **1** abre modal; LOC link secundário; calendário ↔ listagem OK; chip **Pendentes R$ 2.015 (3)** alinhado à lista (UX-030 ✅ R125); Kanban **Pendente 3** — rodada 89/125 | 0 |
| `/fiscal/contracts` | ✅ | N/A | ✅ | 2 | — | Kanban **Ativo 3** / **Finalizado 6** / **Cancelado 5** (R$ 2.015 / 1.017 / 1.155); UX-015 ok — reteste R43 | 5 |
| `/fiscal/simulator` | ✅ | N/A | N/A | 1 | **~8** | 7 presets + valor base R$ 1.000; **Simular** → ICMS (0%) + painéis Legado/Reforma — reteste R43 ✅ | 5 |
| `/fiscal/reports/withholdings` | ✅ | N/A | N/A | 1 | — | Relatório IN 1234/PCR/ISS · **Total retido R$ 0,00** · empty *Nenhuma retenção no período* — rodada 50 | 5 |
| `/fiscal/service-activities` | ✅ | ✅ | ✅ edit | 2 | **8** | **1–2 de 2** (Manutenção/Montagem); create overlay **8 campos fiscais** (LC 116, Descrição*, ISS, exigISSQN, IBGE, cTribMun, NBS, Ativo) — form denso, fora meta W1 — rodadas 40+50 | 5 |

---

## F5 — Financeiro

| Rota | List | Novo | Show | Atrito | Campos 1º paint | Notas | Onda |
|------|------|------|------|--------|-----------------|-------|------|
| `/financial/titles/receivable` | ✅ | ✅ | ✅ | 1 | **4** | **Referência**; chips + filtros URL; **Ver calendário** `?view=calendar` → grid set/2026 com badges por dia (ex. dia **7 → 2** títulos) + toggle **Ver listagem** — rodada **38**; bulk estorno/confirmar (R28–29); **Mais ações** 10 itens — rodadas 7–8, **28–31**, **37** | — |
| `/financial/titles/payable` | ✅ | ✅ create **R132** | ✅ show | 1 | **4** | Bulk **Baixar/Estornar/Cancelar** (quitados manuais também); bulk estorno 2 PIX; chip filtro; cancelar pós-baixa bloqueado (UX-020); **Novo título** picker async + options pré-carregadas — rodadas 25–28, **132** | 0 |
| `/financial/settlements` | ✅ | ✅ modal | N/A | 2 | **5** modal | **12 baixas** · rodapé **R$ 2.316,00** (soma bruta incl. histórico pay/estorno R34); sem show por linha — rodada 36 reteste | 4 |
| `/financial/cash-flow` | ✅ | N/A | N/A | 1 | — | **Provisionado** default **1–20 de 21** (+4 vs R31); **Realizado** `?view=realizado` **12 lanç. · R$ 2.316,00**; chips + Exportar CSV — rodada 36 | 4 |
| `/financial/boletos` | ✅ | N/A | N/A | 1 | — | Empty **0–0** (CNAB); CTAs Pendente baixa/Processar retorno/Gerar remessa (disabled); **Imprimir boletos** em CR gera preview on-the-fly (listagem CNAB permanece vazia até remessa) — rodadas 20, **30** | 4 |
| `/platform/bank-reconciliation` | ✅ | N/A | N/A | 1 | — | Dropzone OFX + Importar OFX — rodada 20 | 6 |

---

## F6/F7 — Plataforma

| Rota | List | Novo | Show | Atrito | Notas | Onda |
|------|------|------|------|--------|-------|------|
| `/platform/report-hub` | ✅ | N/A | ✅ run | 1 | Abas Cadastros/Financeiro/…; Financeiro: 8 cards (Extrato, CP, CR, DRE…); menu **DRE** → redirect hub + overlay DRE (UX-013) — rodadas 20, **30** | E |
| `/platform/import-export` | ✅ | N/A | N/A | 1 | Combobox Parceiros/Produtos/Títulos; dropzone CSV; Baixar modelo; export links — rodada 20 | 6 |
| `/platform/pdv` | ✅ | N/A | ✅ terminal | 1 | — | Ciclo completo CX01: abrir → VEN-11 → **fechar caixa** R$ 350 contado; histórico 2 turnos — rodadas 17–21 | 6 |
| `/ai/chat` | ✅ | ✅ | ✅ | 1 | Lista ações (18 tools); 5 conversas recentes; CTA Abrir assistente/Nova conversa — rodada 20 | 7 |
| `/construtor` | ✅ | ✅ Studio | ✅ edit | 1 | **1** chat | Listagem 1 tela; **Nova tela** → Studio: chat + 4 sugestões + preview Desktop/Tablet/Mobile; Salvar/Publicar — rodada 22 | 7 |
| `/construtor/connections` | ✅ | ✅ | N/A | 1 | — | Empty + copy APIs criptografadas; **Nova conexão** — rodada 22 | 7 |
| `/platform/webhooks` | ✅ | ✅ | ✅ edit | 1 | Create **3** | Edit overlay: URL, Evento (Documento comercial criado), Segredo, switch Ativo — rodada 22 | 6 |

---

## Ondas — escopo para agentes

### Onda 0 — Blockers (PR isolado, sem UX nova)

- UX-001: fix `ChartOfAccounts/Index.jsx`  
- UX-002: chip Pagos em payable  
- UX-003: toggle billing calendário/tabela  

**Teste:** abrir as 3 rotas no browser.

### Onda A — Governança

- Formalizar padrão Picker→Summary em `docs/17` §15  
- Extrair componentes de `SaleReturnCreateForm`  

### Onda B — Operação física

- UX-004: `RentalReturnSearchPicker` + backend `returnableRentals`  
- Envio prefill; painel locação CTA Retornar  

### Onda C — Comercial mínimo

- UX-005, UX-009, UX-011  
- Locação create enxuto; disponibilidade→locação  

### Onda D — Forms pesados

- UX-006, UX-007; compras/cotações  

### Onda E — Shell

- UX-008, UX-010, UX-013; cockpit próxima ação  

---

## Sessões de triagem

| Data | Escopo | Rotas ✅ | Pendente |
|------|--------|----------|----------|
| 2026-09-07 | F0–F6 parcial + reteste P0/P1 pós-impl | ~50 | login, settings aux, construtor, webhooks, matriz ações |
| 2026-09-07 | **UX-W7 browser** — rotas alteradas + fixes | 16 | login, settings aux, construtor, webhooks, matriz ações bulk/Kanban |
| 2026-09-07 | **Rodada 3** — plataforma, cadastros, cockpit, operações | +12 | login/forgot-password, ncms, custom-fields create, price-tables show, Kanban vendas, bulk/ações |
| 2026-09-07 | **Rodada 4** — auth, settings fiscal, Kanban, parceiros | +10 | bulk/ações linha, demais papéis parceiro, Kanban chamados c/ dados, drag Kanban |
| 2026-09-07 | **Rodada 5** — bulk, ações linha/header, CR modal/Kanban | +4 rotas | drag Kanban (gap produto), submit persistência, demais listagens bulk |
| 2026-09-07 | **Rodada 6** — parceiros W1, settings aux, bulk orçamentos | +8 | submit persistência, bulk compras/chamados (demo vazio), representatives/guarantors recontagem explícita |
| 2026-09-07 | **Rodada 7** — submit CR, shows CR/locação/venda, parceiros W1 | +6 | estorno baixa CR, drag Kanban, bulk compras/chamados (demo vazio) |
| 2026-09-07 | **Rodada 8** — estorno baixa CR (manual + bloqueio comercial) | +2 fluxos | drag Kanban, bulk compras/chamados (demo vazio) |
| 2026-09-07 | **Rodada 9** — baixas, show orçamento, empty states operação | +5 | drag Kanban, bulk compras/chamados/O.S. (seed demo) |
| 2026-09-07 | **Rodada 10** — show fiscal, creates operação, gap seed | +6 | UX-014 fix copy, bulk pós-seed, drag Kanban |
| 2026-09-07 | **Rodada 11** — UX-014 impl + bulk/Kanban chamados | +3 | bulk compras/O.S., drag Kanban, seed volume completo |
| 2026-09-07 | **Rodada 12** — show chamado, bulk compras/O.S., seed manual | +4 | drag Kanban, seed idempotente demo |
| 2026-09-07 | **Rodada 13** — show compra PC-1, O.S. OS-1, UX-014 locação, Kanban compras/O.S. | +5 | drag Kanban, seed idempotente |
| 2026-09-07 | **Rodada 14** — menus chamados, show contrato/reserva, hint NF-e compra | +4 | drag Kanban, seed idempotente, transição compra |
| 2026-09-07 | **Rodada 15** — simulador, transição compra, PDV, bug Kanban contratos | +4 | UX-015 fix, drag Kanban, seed idempotente |
| 2026-09-07 | **Rodada 16** — fix UX-015 Kanban contratos | +1 | drag Kanban, seed idempotente, transição compra Confirmada |
| 2026-09-07 | **Rodada 17** — compra Confirmada, abrir caixa PDV | +2 | drag Kanban, seed idempotente, venda PDV |
| 2026-09-07 | **Rodada 18** — venda PDV ponta a ponta (VEN-11) | +1 fluxo | drag Kanban, seed idempotente, erro PDV 500 |
| 2026-09-07 | **Rodada 19** — fix UX-016 PDV + show VEN-11 + seed demo PDV | +2 | drag Kanban, seed idempotente completo |
| 2026-09-07 | **Rodada 20** — plataforma/financeiro + devolução VEN-11 ponta a ponta | +8 | drag Kanban, seed idempotente, retorno locação submit |
| 2026-09-07 | **Rodada 21** — retorno locação submit + fechar caixa PDV | +2 fluxos | drag Kanban, seed idempotente |
| 2026-09-07 | **Rodada 22** — construtor, webhooks edit, settings aux, perfil, vistorias | +7 | drag Kanban, seed idempotente |
| 2026-09-07 | **Rodada 23** — settings aux (7 rotas), transferência submit, fix UX-017/018, vistoria submit | +9 | drag Kanban, seed idempotente, login retest, settings/general |
| 2026-09-07 | **Rodada 24** — auth retest, filiais/users/print-layouts, CP, devoluções Kanban, vistoria show/edit, designer | +8 | drag Kanban, seed idempotente, bulk devoluções (2+ regs), CP create submit manual |
| 2026-09-07 | **Rodada 25** — CP confirmar pagamento + show, depósitos bulk, formas/situações recontagem | +5 | drag Kanban, seed idempotente, bulk devoluções (2+ regs), CP create submit browser |
| 2026-09-07 | **Rodada 26** — CP estorno baixa, bloqueio comercial DEV-1, Kanban/Mais ações CP, reteste create | +4 fluxos | drag Kanban, seed idempotente, bulk devoluções (2+ regs), CP create vazio via automação |
| 2026-09-07 | **Rodada 27** — CP bulk 2 linhas, duplicar título, confirmar pagamentos lote, baixas reteste | +4 fluxos | drag Kanban, seed idempotente, bulk devoluções (2+ regs), CP create vazio via automação |
| 2026-09-07 | **Rodada 28** — CP bulk estorno + chips; cancelar título (guard UX-020); CR bulk confirmar; baixas/fluxo caixa reteste; Kanban CP pós-estorno | +7 fluxos | drag Kanban, seed idempotente, bulk devoluções (2+ regs), CP create vazio, UX-019 |
| 2026-09-07 | **Rodada 29** — CR bulk estorno 1 quitado; barra bulk 2 quitados mesma baixa lote; reteste baixas + fluxo caixa Realizado pós-movimentações | +3 fluxos | drag Kanban, seed idempotente, bulk devoluções (2+ regs), CP create vazio, UX-019, CR estorno lote 2+ |
| 2026-09-07 | **Rodada 30** — boletos empty, conciliação OFX, DRE→report-hub, hub Financeiro, CP/CR F5+Kanban CP, CR Mais ações + Imprimir boletos VEN-10 | +8 rotas/fluxos | drag Kanban, seed idempotente, bulk devoluções, CP create vazio, UX-019/020, CR vencidos chip, transferência submit |
| 2026-09-07 | **Rodada 31** — transferência financeira CR (Caixa Filiais→Conta Corrente R$ 50); reteste fluxo caixa pós-transfer | +2 fluxos | drag Kanban, seed idempotente, bulk devoluções, CP create vazio, UX-019/020, CR chip vencidos, representatives/guarantors |
| 2026-09-07 | **Rodada 32** — CR chip vencidos + cockpit drill-down; representatives/guarantors W1 recontagem; import-export; devoluções Kanban/show | +7 fluxos | drag Kanban, seed idempotente, bulk devoluções (2+ regs), CP create vazio, UX-019/020, CR bulk estorno lote 2 quitados |
| 2026-09-07 | **Rodada 33** — CR bulk misto/comercial, chip Recebidos, cockpit Pagar hoje→CP; CP Novo título (create falha automação); reteste baixas/fluxo/transferências estoque | +9 fluxos | drag Kanban, seed idempotente, bulk devoluções, CP create submit, UX-019/020, CR estorno 2 manuais mesma baixa |
| 2026-09-07 | **Rodada 34** — CP bulk pay lote + estorno (UX-019), cancelar título UX-020, duplicar título Audit R34 | +5 fluxos | drag Kanban, seed idempotente, bulk devoluções, CP Novo título vazio, UX-019/020 impl, CR estorno lote |
| 2026-09-07 | **Rodada 35** — parceiros leads/owners/carriers W1 recontagem browser; baixas 12 pós-R34 | +4 rotas | drag Kanban, seed idempotente, bulk devoluções, CP Novo título, UX-019/020 impl, cockpit widgets restantes |
| 2026-09-07 | **Rodada 36** — cockpit KPIs financeiro/operacional; fluxo caixa Provisionado/Realizado pós-R34; fornecedores/funcionários W1; CP Novo título reteste | +7 fluxos | drag Kanban, seed idempotente, bulk devoluções, CP create submit, UX-019/020 impl, CR estorno lote, clients W1 recontagem |
| 2026-09-07 | **Rodada 37** — clientes W1; CR chips A vencer/Vencem hoje (URL direta); envios↔cockpit; locações chip Ativo; cockpit Receber hoje clique falha | +8 fluxos | drag Kanban, seed idempotente, bulk devoluções, CP create submit, UX-019/020 impl, CR estorno lote, cockpit drill-down clique, produtos W1 |
| 2026-09-07 | **Rodada 38** — produtos listagem/create W1 recontagem | +1 rota | drag Kanban, seed idempotente, bulk devoluções, CP create, UX-019/020, CR calendário, cockpit Parceiros/Produtos drill-down |
| 2026-09-07 | **Rodada 39** — unidades, etiquetas, serviços, estoque, devoluções venda | +5 rotas | drag Kanban, seed idempotente, bulk devoluções, CP create, cockpit drill-down clique |
| 2026-09-07 | **Rodada 40** — tabelas preço, atividades serviço, movimentações, filiais, depósitos | +5 rotas | drag Kanban, seed idempotente, bulk devoluções, CP create, cockpit drill-down clique |
| 2026-09-07 | **Rodada 41** — disponibilidade+calendário UX-009, orçamentos W3, retornos locação, grupos tributários, NCM | +5 rotas | drag Kanban, seed idempotente, bulk devoluções, CP create, CR bulk estorno lote, orçamento Kanban quirk |
| 2026-09-07 | **Rodada 42** — CR bulk reteste R29/R33, reservas show, naturezas+ICMS create, CP Novo título parcial | +6 fluxos | drag Kanban, seed idempotente, bulk devoluções, CP create submit, CR estorno lote 2 manuais, cockpit drill-down clique |
| 2026-09-07 | **Rodada 43** — modelos contrato, chip Dependentes retorno, cockpit drill-down JS, contratos/orçamentos Kanban, simulador reteste | +6 fluxos | drag Kanban DnD, seed idempotente, bulk devoluções, CP create submit, CR estorno lote, cockpit browser_click |
| 2026-09-07 | **Rodada 44** — retenções, cockpit Abrir lista→CP, cotações compra create, calendário faturamento, plano contas UX-001, CR Abertura pós-R29, devoluções bulk reteste | +7 fluxos | drag Kanban DnD, seed idempotente, bulk devoluções, CP create submit, CR estorno lote 2 manuais mesma baixa |
| 2026-09-07 | **Rodada 45** — centros de custo, compras create/kanban, cockpit Abrir lista CR, fluxo caixa Realizado, hub/boletos/conciliação, import-export reteste | +10 fluxos | drag Kanban DnD, seed idempotente, bulk devoluções, CP create submit, CR estorno lote, cockpit browser_click |
| 2026-09-07 | **Rodada 46** — vendas list/kanban/show VEN-11, chamados list/kanban/show CH-6, tributações edit modal, docs fiscais listagem, custom-fields empty, partner-origins, cockpit Envios JS | +12 fluxos | drag Kanban DnD, seed idempotente, bulk devoluções, CP create submit, CR estorno lote, cockpit Parceiros drill-down |
| 2026-09-07 | **Rodada 47** — cockpit Parceiros/Produtos JS drill-down, abas Comercial/Financeiro/Operação, orçamento Kanban+show ORC-2026-001, doc fiscal show STUB-NFS-0001, contact-types/custom-fields create modal, price-tables edit grid 50 SKUs, etiquetas designer | +14 fluxos | drag Kanban DnD, seed idempotente, bulk devoluções, CP create submit, CR estorno lote |
| 2026-09-07 | **Rodada 48** — cockpit Retornos/Vistorias/Locações drill-down, abas Vendas+Locações, envio show LOC-ROM-DEMO-001, locação show LOC-2026-001 hero Gerar cobrança, print layout designer Boleto | +10 fluxos | drag Kanban DnD, seed idempotente, bulk devoluções, CP create submit, CR estorno lote |
| 2026-09-07 | **Rodada 49** — cockpit abas Estoque/Fiscal/Atendimentos/O.S./Compras, drill-downs Devoluções/Chamados/NF/Ciclos/Saldo/Pedidos, shows DEV-1+OS-1, O.S. Kanban | +14 fluxos | drag Kanban DnD, seed idempotente, bulk devoluções, CP create submit, CR estorno lote, cockpit stock drill-down sem filtro |
| 2026-09-07 | **Rodada 50** — cockpit Movimentações 7d+Sem prazo O.S.+Abrir lista CR; movimentação painel+Ver origem; retenções+atividades+show PC-1; devoluções bulk reteste (1 reg) | +10 fluxos | drag Kanban DnD, seed idempotente, bulk devoluções, CP create submit, CR estorno lote, cockpit stock drill-down sem filtro |
| 2026-09-07 | **Rodada 51** — cockpit Locações vencendo/parciais+Abrir lista CR/CP hoje+Atendimentos; show CH-6 hero; unidades reteste | +11 fluxos | drag Kanban DnD, seed idempotente, bulk devoluções, CP create submit, CR estorno lote, cockpit Vencendo 7d + SLA em risco drill-down sem filtro |
| 2026-09-07 | **Rodada 52** — cockpit Orçamentos/Vendas no mês/Devoluções+Receber/Pagar 7d+Aguardando encerramento; Kanban chamados badge Em risco; SLA/custom-fields/NCM create; webhooks+construtor reteste | +16 fluxos | drag Kanban DnD, seed idempotente, bulk devoluções, CP create submit, CR estorno lote, cockpit Aguardando encerramento + Receber 7d drill-down sem filtro/KPI≠lista |
| 2026-09-07 | **Rodada 53** — cockpit Financeiro Receber a vencer/Recebidos/Pagos+Pagar a vencer; KPI 0 empty vs Propostas/Negociações/Com reserva sem filtro; naturezas+campos obrigatórios+construtor connections+ICMS create; CP Novo título overlay W5 | +15 fluxos | drag Kanban DnD, seed idempotente, bulk devoluções, CP create submit, CR estorno lote, cockpit KPI 0 sem filtro (Propostas/Negociações/Com reserva) |
| 2026-09-07 | **Rodada 54** — Construtor de telas+classificações/canais+grupos tributários create+reservas show; simulador fiscal Simular; assistente IA; cockpit O.S. Sem prazo 3; tipos endereço create+config PDV reteste | +12 fluxos | drag Kanban DnD, seed idempotente, bulk devoluções, CP create submit, CR estorno lote, cockpit O.S. KPI 0 drill-down (Vencidas), PDV terminal completo |
| 2026-09-07 | **Rodada 55** — etiquetas listagem+designer overlay; import-export reteste; PDV balcão+abrir caixa modal; caixas/balanças PDV create; cockpit O.S. Hoje 0 empty | +10 fluxos | drag Kanban DnD, seed idempotente, bulk devoluções, CP create submit, CR estorno lote, cockpit O.S. Vencidas/Amanhã/Futuras/prioridade 0 drill-down, PDV terminal pós-abertura |
| 2026-09-07 | **Rodada 56** — plataforma empresas+webhooks create; PDV histórico turnos+parametrização+cadastro caixas; cockpit O.S. KPI 0 matriz completa; correção R54 Vencidas 0 | +12 fluxos | drag Kanban DnD, seed idempotente, bulk devoluções, CP create submit, CR estorno lote, PDV terminal pós-abertura, cockpit KPI 0 outros módulos |
| 2026-09-07 | **Rodada 57** — PDV terminal CX01 abrir→busca betoneira→carrinho→cancelar→F8 fechar caixa | +1 fluxo completo | drag Kanban DnD, seed idempotente, bulk devoluções, CP create submit, CR estorno lote, cockpit KPI 0 outros módulos, PDV finalize venda reteste |
| 2026-09-07 | **Rodada 58** — webhook/empresa edit; PDV settings 3 abas detalhadas; cockpit Propostas/Com reserva drill-down vazio; Negociações 0→rentals reteste | +8 fluxos | drag Kanban DnD, seed idempotente, bulk devoluções, CP create submit, CR estorno lote, cockpit drill-down `/cockpit/drilldown/*` shell vazio, PDV finalize venda |
| 2026-09-07 | **Rodada 59** — CP Novo título W5 overlay+picker bloqueado; Duplicar Audit R34→Audit R59 dup CP R$99 persistido | +2 fluxos | drag Kanban DnD, seed idempotente, bulk devoluções, CP create picker automação, CR estorno lote, cockpit drill-down shell vazio |
| 2026-09-07 | **Rodada 60** — PDV CX01 abrir→BET-400→pagamento Dinheiro→finalize **VEN-12** R$350 (UX-016 reteste OK) | +1 fluxo E2E | drag Kanban DnD, seed idempotente, bulk devoluções 2+ regs, CP create picker automação, CR estorno lote, cockpit drill-down shell vazio |
| 2026-09-07 | **Rodada 61** — devoluções list/kanban/bulk 1 reg+Nova devolução VEN-12 form; import-export reteste; show VEN-12 pós-PDV | +7 fluxos | drag Kanban DnD, seed idempotente, bulk devoluções 2+ regs, CP create picker, CR estorno lote, cockpit drill-down shell vazio |
| 2026-09-07 | **Rodada 62** — cockpit Pagar hoje/Receber vencidos; CR bulk VEN-11+12; calendário URL 500 | +7 fluxos | drag Kanban DnD, seed idempotente, bulk devoluções 2+, CP create picker, CR estorno lote, cockpit shell vazio |
| 2026-09-07 | **Rodada 63** — CR Ver calendário UI; Novo cliente W1; baixas; fluxo caixa Realizado VEN-12 | +4 fluxos | idem |
| 2026-09-07 | **Rodada 64** — CEP API+quirk; abas Endereços/Contatos; fornecedor; cockpit Financeiro | +7 fluxos | idem |
| 2026-09-07 | **Rodada 65** — lead W1+Tornar cliente; DataTable Colunas/Filtro; PDV F8 breakdown — | +8 fluxos | idem + PDV Vendas (Dinheiro) breakdown |
| 2026-09-07 | **Rodada 66** — transportadoras create; boletos empty; conciliação `/platform/…`; histórico turnos 4 | +5 fluxos | idem + rota `/financial/bank-reconciliation` 404 |
| 2026-09-07 | **Rodada 67** — funcionários/representantes/avalistas/proprietários W1 reteste; DRE→hub; `/financial/dre` 404 | +7 fluxos | idem + W1 funcionário com CPF+endereço (~13 campos vs matriz 3) |
| 2026-09-07 | **Rodada 68** — filiais W2+aba Endereço; depósitos; tenants create; **P0** guarantors/owners removidos → cockpit 500 | +6 fluxos | idem + papéis avalista/proprietário 404; abas `partners.*.index` |
| 2026-09-07 | **Rodada 69** — clientes reteste AddressFields+Telefone 2; users; formas pgto; contas financeiras; label menu | +6 fluxos | idem + abas órfãs `partners.*.index`; forma pgto create densa |
| 2026-09-07 | **Rodada 70** — plano contas+centros custo; config gerais+numerações VEN-13; CEP React state quirk | +5 fluxos | idem |
| 2026-09-07 | **Rodada 71** — config gerais abas; print-layouts 14; tipos endereço; label Movimentações≠Locação | +6 fluxos | idem + SMTP UI truncada |
| 2026-09-07 | **Rodada 72** — tipos contato/origens/classificações/canais; situações 97 chip Locação 15 | +6 fluxos | idem |
| 2026-09-07 | **Rodada 73** — campos extras/obrigatórios; Notificações+SMTP stubs (UX-021/022); balanças PDV; SLA; fechar abas órfãs | +7 fluxos | idem + UX-021/022 |
| 2026-09-07 | **Rodada 74** — caixas+config PDV 3 abas; webhooks; Construtor 3 telas; conexões; import-export; IA | +8 fluxos | idem |
| 2026-09-07 | **Rodada 75** — simulador; retenções; disponibilidade+calendário (UX-023); ICMS 15; baixas 13; tributações 3 | +8 fluxos | idem + UX-023 |
| 2026-09-07 | **Rodada 76** — fluxo caixa 22/13; NCM empty; naturezas+UX-024; boletos; modelos 3; relatórios financeiros | +7 fluxos | idem + UX-024 |
| 2026-09-07 | **Rodada 77** — estoque 16; movimentações 42+painel; transferências create; reservas 24+show; DRE→hub; carnê print | +7 fluxos | idem |
| 2026-09-07 | **Rodada 78** — envios/retornos/vistorias reteste; devoluções **2 regs**+bulk bar; Extrato hub 29 | +7 fluxos | Kanban DnD, CP create, CR estorno lote |
| 2026-09-07 | **Rodada 79** — hub CP/CR/contas bancárias; Kanban chamados sem DnD; UX-025 hang Abrir | +5 fluxos | idem + UX-025 |
| 2026-09-07 | **Rodada 80** — hub centro/comissão/plano; UX-025 Abrir reteste; leftover financeiro + fluxo | +6 fluxos | Kanban DnD, CP create, CR estorno lote |
| 2026-09-07 | **Rodada 81** — hub Cadastros/Vendas/Estoque/NF-e/Auditoria; Ctrl+K; Notificações; Gia | +8 fluxos | idem |
| 2026-09-07 | **Rodada 82** — hub Contratos/Vendas/O.S./Fiscal; UX-026 KPI≠relatório; ABC/NFC-e | +10 fluxos | idem + UX-026 |
| 2026-09-07 | **Rodada 83** — hub Estoque completo; Cadastros extras; Ranking; Assinaturas; Auditoria KPI 266 | +9 fluxos | idem |
| 2026-09-07 | **Rodada 84** — Assistente IA; Construtor; Webhooks; Empresas; Import/Export; atividades; bens BET-400 | +8 fluxos | Kanban DnD, CP create, CR estorno lote |
| 2026-09-07 | **Rodada 85** — CP Novo título picker Urban OK; submit automação falha; Kanban DnD; conexões Construtor create | +3 fluxos | Kanban DnD (produto), CP create submit, CR estorno lote |
| 2026-09-07 | **Rodada 86** — bulk devoluções confirm UX-027; CR 2 quitados VEN-12+11 sem Estornar | +2 fluxos | Kanban DnD, CP create submit, CR estorno 2 manuais mesma baixa |
| 2026-09-07 | **Rodada 87** — CR Duplicar×2 + baixa lote R$200 + estorno lote; UX-028; baixas 15 | +4 fluxos | Kanban DnD, CP create submit |
| 2026-09-07 | **Rodada 88** — CP create falha automação; Duplicar R88; fluxo Realizado UX-029; Kanban vendas | +4 fluxos | Kanban DnD (produto), CP Novo título create |
| 2026-09-07 | **Rodada 89** — faturamento calendário/lista/Kanban UX-030; Processar; boletos; contratos; SLA create; drilldown UX-031 | +7 fluxos | Kanban DnD, CP create |
| 2026-09-07 | **Rodada 90** — Abrir lista CR; disponibilidade `/availability`+dia 7 UX-023; reservas show; transferências create; Shift+click drilldown | +7 fluxos | Kanban DnD, CP create |
| 2026-09-07 | **Rodada 91** — Notif/SMTP/Domínio stubs UX-032; naturezas UX-024; hub Abrir Auditoria/DRE OK vs `_record` inválido; fluxo Realizado UX-029 | +7 fluxos | Kanban DnD, CP create |
| 2026-09-07 | **Rodada 92** — CP create picker OK + root cause `defaults.type` UX-033; envios/vistorias create; Notificações empty | +5 fluxos | Kanban DnD |
| 2026-09-07 | **Rodada 93** — retornos create tabular; locação create+show LOC-2; hub Abrir CP OK (UX-025); PDV terminal | +7 fluxos | Kanban DnD, CP create (UX-033) |
| 2026-09-07 | **Rodada 94** — orçamentos Kanban+show ORC-25+create; fiscal show PC-5+novo picker; UX-034 Converter | +6 fluxos | Kanban DnD, CP create (UX-033) |
| 2026-09-08 | **Rodada 95** — vendas show+create; cotação compra empty+create; chamado create; compras PC-2+Nova (UX-035) | +7 fluxos | Kanban DnD, CP create (UX-033) |
| 2026-09-08 | **Rodada 96** — O.S. Kanban+show+create UX-036; produtos create; CR chips; estoque Ajuste | +7 fluxos | Kanban DnD, CP create (UX-033) |
| 2026-09-08 | **Rodada 97** — serviços/filiais create; devolução DEV-2 show; baixas 15 + Nova baixa | +6 fluxos | Kanban DnD, CP create (UX-033), O.S. UX-036 |
| 2026-09-08 | **Rodada 98** — depósitos/tabelas preço; carriers create UX-037; movimentações 42 + painel | +7 fluxos | Kanban DnD, CP create, O.S. UX-036 |
| 2026-09-08 | **Rodada 99** — suppliers/reps/leads create densos (UX-037); envio show; plano contas UX-001 OK | +6 fluxos | Kanban DnD, CP create, O.S. UX-036 |
| 2026-09-08 | **Rodada 100** — employees UX-037; centros OK; formas UX-038; atividades 8 campos | +5 fluxos | Kanban DnD, CP create, O.S. UX-036 |
| 2026-09-08 | **Rodada 101** — clients UX-037; users/layouts/vistorias OK; contas ~8 + UX-039; conciliação OFX | +7 fluxos | Kanban DnD, CP create, O.S. UX-036 |
| 2026-09-08 | **Rodada 102** — UX-033 Tipo=receber em CP; stubs Notif/SMTP/Domínio; UX-029/030; canais/tipos OK; Kanban orç | +8 fluxos | Kanban DnD, CP create, O.S. UX-036 |
| 2026-09-08 | **Rodada 103** — auxiliares 1 campo; situações UX-040; caixas PDV; naturezas UX-024; O.S. ~23 UX-036 | +8 fluxos | Kanban DnD, CP create, O.S. UX-036 |
| 2026-09-08 | **Rodada 104** — custom-fields/obrigatórios/PDV; NCM; tributações; ICMS UX-041; modelos; simulador; boletos; retenções | +10 fluxos | Kanban DnD, CP create, O.S. UX-036 |
| 2026-09-08 | **Rodada 105** — PDV hub CX01 aberto; tenants UX-042; webhooks/Construtor/IA/import; SLA ~12 | +8 fluxos | Kanban DnD, CP create, O.S. UX-036 |
| 2026-09-08 | **Rodada 106** — devoluções UX-027; faturamento UX-030; contratos Kanban; NF; locações; estoque 16/42 | +8 fluxos | Kanban DnD, CP create, O.S. UX-036 |
| 2026-09-08 | **Rodada 107** — envios/retornos/tickets W4; baixas 15; fluxo UX-029; transfers create; disponibilidade 31 | +8 fluxos | Kanban DnD, CP create, O.S. UX-036 |
| 2026-09-08 | **Rodada 108** — cotações empty+create; compras UX-035; reservas 24; vistorias; serviços; CP UX-033; unidades | +9 fluxos | Kanban DnD, CP create, O.S. UX-036 |
| 2026-09-08 | **Rodada 109** — etiquetas/produtos/filiais/depósitos; O.S. UX-036; Notif/SMTP; vendas 12; calendário UX-023 | +10 fluxos | Kanban DnD, CP create, O.S. UX-036 |
| 2026-09-08 | **Rodada 110** — clientes UX-037; leads/CR; ORC-25 UX-034; Domínio UX-032; hub relatórios; plano contas | +9 fluxos | Kanban DnD, CP create, O.S. UX-036 |
| 2026-09-08 | **Rodada 111** — CP UX-033; compras UX-035; formas UX-038; situações UX-040; naturezas UX-024; ICMS UX-041; bulk UX-027; locações | +9 fluxos | Kanban DnD, CP create, O.S. UX-036 |
| 2026-09-08 | **Rodada 112** — faturamento UX-030 (chips 0 na listagem); fluxo UX-029; tenants UX-042; contas UX-039; NF/contratos/boletos/PDV | +10 fluxos | Kanban DnD, CP create, O.S. UX-036 |
| 2026-09-08 | **Rodada 113** — CP UX-033; O.S. UX-036; calendário UX-023; retenções; simulador; baixas 15; chamados W4; conciliação; transfers | +10 fluxos | Kanban DnD, CP create, O.S. UX-036 |
| 2026-09-08 | **Rodada 114** — clients UX-037; compras UX-035; Notif/SMTP; naturezas UX-024; formas UX-038; envios W4; vendas 12 | +9 fluxos | Kanban DnD, CP create, O.S. UX-036 |
| 2026-09-08 | **Rodada 115** — faturamento UX-030; fluxo UX-029; Domínio UX-032; situações UX-040; ICMS UX-041; bulk UX-027; reservas/retornos | +9 fluxos | Kanban DnD, CP create, O.S. UX-036 |
| 2026-09-08 | **Rodada 116** — CP UX-033; ORC UX-034; O.S. UX-036; clients UX-037; tenants UX-042; contas UX-039; webhooks/SLA/movimentações/centros/hub | +10 fluxos | Kanban DnD, CP create, O.S. UX-036 |
| 2026-09-08 | **Rodada 117** — faturamento UX-030; fluxo UX-029; compras UX-035; formas UX-038; Notif/SMTP; calendário UX-023; naturezas UX-024; vendas/envios | +10 fluxos | Kanban DnD, CP create, O.S. UX-036 |
| 2026-09-08 | **Rodada 118** — CP UX-033; bulk UX-027; situações UX-040; ICMS UX-041; Domínio UX-032; baixas/chamados/PDV | +9 fluxos | Kanban DnD, CP create, O.S. UX-036 |
| 2026-09-08 | **Rodada 119** — O.S. UX-036; clients UX-037; tenants UX-042; contas UX-039; locações/contratos/NF/CR/transfers | +10 fluxos | Kanban DnD, CP create, O.S. UX-036 |
| 2026-09-08 | **Rodada 120** — CP UX-033; stubs UX-021/022/032; faturamento UX-030; fluxo UX-029; compras/formas/orçamentos | +10 fluxos | Kanban DnD, CP create, O.S. UX-036 |
| 2026-09-08 | **Rodada 121** — tenants UX-042; naturezas UX-024; situações UX-040; ICMS UX-041; baixas/chamados/PDV/CR | +8 fluxos | Kanban DnD, CP create, O.S. UX-036 |
| 2026-09-08 | **Rodada 122** — reservas/envios/retornos/vistorias; tenants plataforma; webhooks/import-export; serviços/relatórios | +8 fluxos | Kanban DnD, CP create, O.S. UX-036 |
| 2026-09-08 | **Rodada 123** — cockpit comercial/financeiro; vendas/locações/orçamentos; fiscal docs/faturamento; CP/fluxo | +8 fluxos | Kanban DnD, CP create, O.S. UX-036 |
| 2026-09-08 | **Rodada 124** — settings/admin; formas/contas/situações; stubs gerais; tenants/ICMS | +8 fluxos | Kanban DnD, CP create, O.S. UX-036 |
| 2026-09-08 | **Rodada 125** — pós-impl plano UX: UX-021–042 reteste completo (settings/forms/O.S./compras/naturezas/converter) | +16 fluxos | Kanban DnD, CP create (UX-033 ✅), bulk devoluções |
| 2026-09-08 | **Rodada 126** — UX-034 create essencial: Operação comercial (depósito/pagamento) no orçamento | +2 fluxos | ORC-25 legado sem metadata |
| 2026-09-08 | **Rodada 127** — UX-019 toast CP bulk estorno; UX-027 plural devoluções bulk | +2 fluxos | UX-020/023/025–028/031 |
| 2026-09-08 | **Rodada 128** — UX-020 ocultar cancelar título com baixa; UX-028 duplicar sem parceiro | +2 fluxos | UX-023/025–026/031 |
| 2026-09-08 | **Rodada 129** — UX-023 chips dia selecionado; UX-025 hub _record inválido; UX-031 cockpit drilldown GET | +3 fluxos | UX-026 |
| 2026-09-08 | **Rodada 130** — UX-026 KPI hub alinhados ao mês atual (vendas/os/logs); totais relatório sem cap per_page | +3 fluxos | Kanban DnD, CP create, bulk devoluções |
| 2026-09-08 | **Rodada 131** — bulk devoluções 2 regs E2E; teste `SaleReturnTest` exclusão em lote | +1 fluxo | Kanban DnD, CP create |
| 2026-09-08 | **Rodada 132** — CP **Novo título** E2E; `SearchSelect` async + options pré-carregadas; fix 500 `withholding_amount` null | +2 fluxos | Kanban DnD, CR estorno lote 2 manuais |
| 2026-09-08 | **Rodada 133** — cockpit drill-down `listParams`: estoque TQL, locações 7d, receber/pagar 7d scopes | +3 fluxos | Kanban DnD, propostas/negociações redirect, CR estorno lote |
| 2026-09-08 | **Rodada 134** — rotas `/commercial/proposals` e `/negotiations`; drill-down KPI ≠ lista corrigido | +2 fluxos | Kanban DnD, seed idempotente |
| 2026-09-08 | **Rodada 135** — CR bulk baixa+estorno 2 manuais mesma baixa lote (R87a/b reteste E2E) | +1 fluxo | Kanban DnD, seed idempotente |
| 2026-09-08 | **Rodada 136** — cockpit drill-down `browser_click` KPI + faixa prioridades; teste idempotência `DemoConstructionRentalSeeder` | +3 fluxos | Kanban DnD |
| 2026-09-08 | **Rodada 137** — limpeza títulos debug CP; cockpit Estoque drill-down saldo zerado + movimentações 7d | +3 fluxos | Kanban DnD |
| 2026-09-08 | **Rodada 138** — devoluções cockpit listParams preventivo; drill-down envios reteste | +3 fluxos | Kanban DnD |
| 2026-09-08 | **Rodada 139** — limpeza *Audit R87a/b* CR; cockpit drill-downs Geral/Comercial/Operação `browser_click` | +6 fluxos | Kanban DnD |
| 2026-09-08 | **Rodada 140** — cockpit drill-downs abas Locações/Fiscal/Operação `browser_click` (KPI ↔ lista) | +7 fluxos | Kanban DnD |
| 2026-09-08 | **Rodada 141** — cockpit drill-downs abas Financeiro/O.S./Atendimentos `browser_click` | +5 fluxos | Kanban DnD, limpeza CP audit |

### Matriz ações — bulk / linha / Kanban (rodadas 5–6)

| Rota | Bulk (2+ linhas) | Mais ações linha | Mais ações header | Kanban toggle | Drag coluna |
|------|------------------|------------------|-------------------|---------------|-------------|
| `/operation/sales` | ✅ Cancelar selecionados + Limpar | ✅ Ver venda, Cancelar (card) | — | ✅ 1 coluna Aprovada | ❌ N/A |
| `/commercial/quotations` | ✅ Cancelar selecionados + Limpar | ✅ Duplicar, Imprimir, Cancelar (tabela); Ver/Converter/Editar/Cancelar (card) | — | ✅ Em aberto + Pendente | ❌ **Não implementado** |
| `/financial/titles/receivable` | ✅ **Baixar + Estornar + Cancelar + Limpar** (1 em aberto manual, ex. Abertura); quitado **comercial** solo (VEN-9) → só **Baixar + Limpar**; misto em aberto+comercial quitado → só **Baixar + Limpar**; 2 quitados **mesma baixa lote manual** → **Estornar selecionados** + toast *Recebimentos estornados.* ✅ **R87** (R29 barra só Baixar+Limpar era cenário diferente / seed) | ✅ Duplicar título, Imprimir fatura | ✅ 10 itens; **Imprimir boletos/carnês disabled** sem seleção; com em aberto → habilitados; **Transferências entre contas** → modal overlay (sem index `/financial/transfers`) — R30–31 | ✅ Em aberto + Confirmado | ❌ **Não implementado** |
| `/settings/contact-types` | ✅ Excluir selecionados + Limpar | — (Editar/Excluir inline) | — | — | — |
| `/settings/partner-origins` | ✅ Excluir selecionados + Limpar | — | — | — | — |
| `/operation/purchases` | ✅ **Excluir selecionados** + Limpar (5 regs) | ✅ Visualizar, Editar, Imprimir DANFE/compra, Excluir (inline); card **Mais ações** idem | — | ✅ coluna **Em aberto** (5 cards PC-1…5) | ❌ **Não implementado** |
| `/operation/tickets` | ✅ **Cancelar chamados** + Limpar (6 regs) | ✅ Ver chamado inline; **Mais ações** (card/linha) → Ver chamado, **Cancelar chamado** | — | ✅ coluna **Aberto** (6 cards) | ❌ **Não implementado** |
| `/operation/service-orders` | ✅ **Cancelar selecionados** + Limpar (3 regs) | ✅ Detalhe, Imprimir, Emitir NFS-e, Editar inline; **Mais ações** → Cancelar | — | ✅ coluna **Em aberto** (3 cards) | ❌ **Não implementado** |
| `/fiscal/contracts` | — | — | — | ✅ colunas **Ativo** (4), **Finalizado** (5), **Cancelado** (5); card → show overlay | ❌ **Não implementado** |
| `/operation/returns` | ✅ **Excluir selecionados** + Limpar (**2 regs** R78) | ✅ Visualizar, Imprimir, Excluir | — | ✅ coluna **Aprovada** | ❌ **Não implementado** |
| `/settings/warehouses` | ✅ **Excluir selecionados** + Limpar (2 linhas) | — (Editar/Excluir inline) | — | — | — |
| `/financial/titles/payable` | ✅ **Baixar + Estornar + Cancelar + Limpar** (2 em aberto **ou** 2 quitados manuais); misto aberto+quitado → só **Baixar + Limpar** | ✅ manual aberto: Confirmar/Editar + **Mais ações** → Duplicar, Cancelar; quitado/comercial: Duplicar, Imprimir fatura/recibo (sem Cancelar comercial) | ✅ 10 itens (Confirmar/Cancelar conf., Importar, Exportar, Agrupar… — habilitam com seleção) | ✅ **Em aberto** + **Confirmado** (pós-estorno: 2+1) | ❌ **Não implementado** |

**Gap Kanban drag:** `KanbanBoard.jsx` não usa DnD — só navegação por teclado (`useKanbanShortcuts`: j/k/h/l, Enter, Shift+V). Cards não têm `draggable`. Mudança de coluna exige ação de negócio (ex.: Converter, Confirmar), não arrastar. Registrar como backlog UX se drag for requisito.

**UX-015 — Kanban contratos (✅ rodada 16):** listagens sem `cardActions` passavam `null` ao `KanbanCard`, que fazia `actions.length` antes do default `[]`. Fix em `KanbanCard.jsx` + `KanbanBoard.jsx`. Reteste: `?view=kanban` → 3 colunas com cards; clique LOC-ROM-DEMO-001 abre overlay.

**Modal Confirmar recebimento (CR):** abre imediato ao clicar inline; título "Confirmar recebimento"; **3 campos** visíveis (forma pagamento default Boleto); Cancelar fecha sem persistir (rodada 5). **Submit persistência (rodada 7):** VEN-8 Patricia Gomes R$ 110,00 → modal fecha; linha **Quitado**; chip **Recebidos** sobe de R$ 108 (2) para **R$ 218 (3)**; saldo some da listagem.

**Modal Confirmar pagamento (CP) — rodada 25:** abre imediato ao clicar inline; título *Confirmar pagamento*; campos **Conta financeira**, **Forma de pagamento*** (obrigatório — botão submit disabled até selecionar), **Valor** R$ 250 prefilled, **Data da baixa**, Observações. Submit **PIX** → modal fecha; linha **Aluguel audit R25** → **Quitado**; chip **Vencem hoje** R$ 250 (1)→**R$ 0 (0)**; **Pagos** R$ 350 (1)→**R$ 600 (2)**.

**Modal Confirmar pagamentos em lote (CP) — rodada 27:** bulk bar **Baixar selecionados** (2 em aberto) → modal *Confirmar pagamentos*; resumo **2 título(s) · total R$ 500,00**; forma **PIX** → toast *Baixas registradas.*; **Pagos** R$ 350 (1)→**R$ 850 (3)**; **Vencem hoje** zera; 3 linhas **Quitado**. Seleção mista (aberto+quitado): barra só **Baixar + Limpar** (sem Estornar/Cancelar).

**Modal Estornar confirmações em lote (CP) — rodada 28:** 2 quitados manuais (R25 + R27 dup) → barra **Estornar selecionados**; modal *Estornar confirmações em lote?* (*As baixas dos títulos selecionados serão estornadas.*) → **Estornar**; toast **"Recebimentos estornados."** (UX-019 — copy CR em CP); **Pagos** R$ 850 (3)→**R$ 350 (1)**; **Vencem hoje** R$ 0 (0)→**R$ 500 (2)**; linhas recuperam **Confirmar pagamento** + saldo R$ 250.

**Cancelar título CP (rodada 28):** linha manual *Audit R27 dup CP* → **Mais ações → Cancelar título** → modal *Cancelar título?* (*permanecerá no histórico*) → **Sim, cancelar**; título **permanece em aberto** (guard `FinancialSettlement` — *baixas financeiras*, mesmo estornadas); ação continua visível (UX-020). Show: aba **Baixas 1** vs hero **Pago R$ 0 / 0 baixas** (baixa histórica estornada).

**Modal Confirmar recebimentos em lote (CR) — rodada 28:** bulk **Abertura de caixa** R$ 100 + **VEN-9** R$ 48 → modal *Confirmar recebimentos* · **2 título(s) · R$ 148,00**; conta **Caixa Filiais**; forma **PIX**; submit (botão disabled durante processamento) → toast *Baixas registradas.*; **Recebidos** R$ 468 (3)→**R$ 616 (5)**; linhas **Quitado**; baixas **8→10**; fluxo caixa **Realizado 8→10** lanç. **R$ 1.668→R$ 1.816**.

**Modal Estornar confirmações em lote (CR) — rodada 29:** 1 quitado manual (*Abertura de caixa*) → barra **Estornar selecionados**; modal *Estornar confirmações em lote?* → **Estornar**; toast *Recebimentos estornados.*; **Recebidos** R$ 616 (5)→**R$ 516 (4)**; **Vencem hoje** R$ 12 (1)→**R$ 112 (2)**; linha recupera **Confirmar recebimento** + saldo R$ 100. **Nota:** selecionar **Abertura + VEN-9** (2 quitados da **mesma baixa lote** R28) → barra reduzida só **Baixar + Limpar** (sem Estornar) — diferente de CP com 2 quitados manuais distintos.

**Estorno baixa CR (rodada 8):**

| Cenário | Registro | Resultado browser |
|---------|----------|-------------------|
| Título **manual** | Abertura de caixa R$ 100 | Show → aba **Baixas** → **Estornar** + motivo → confirmação dupla; baixa fica **Estornado em …**; hero volta **Em aberto** / Saldo R$ 100; listagem recupera **Confirmar recebimento**; chips **Recebidos** R$ 218 (3)→**R$ 118 (2)**; **Vencem hoje** R$ 12 (1)→**R$ 112 (2)**; Kanban card volta coluna **Em aberto** |
| Título **comercial** | VEN-8 (venda) | Aba Baixas: **sem botão Estornar**; copy *"Este título foi gerado por um documento comercial. Cancele ou estorne pelo documento de origem."* — comportamento esperado |

**Estorno baixa CP (rodada 26):**

| Cenário | Registro | Resultado browser |
|---------|----------|-------------------|
| Título **manual** | Aluguel audit R25 R$ 250 | Show → aba **Baixas 1** → **Estornar** + motivo *Audit R26 estorno teste* → confirmação dupla; toast *Baixa estornada.*; hero **Saldo a pagar R$ 250** / *Vence hoje*; listagem **Saldo R$ 250** + **Confirmar pagamento**; chips **Pagos** R$ 600 (2)→**R$ 350 (1)**; **Vencem hoje** R$ 0 (0)→**R$ 250 (1)**; Histórico 2→**3**; 0 baixas ativas |
| Título **comercial** | DEV-1 (devolução) | Aba Baixas: baixa R$ 350 · Dinheiro · Caixa Filiais · *Confirmação automática à vista*; **sem botão Estornar**; copy *"Este título foi gerado por um documento comercial. Cancele ou estorne pelo documento de origem."* — espelho CR |

---

### Matriz show — overlay interno (rodada 7)

| Entidade | Rota | Padrão UI | Abas / seções | Hero / CTAs |
|----------|------|-----------|---------------|-------------|
| Título CR | `/financial/titles/receivable` | Overlay + `ModuleTabsShell` | **Resumo**, **Baixas** (badge), **CNAB**, **Histórico**, **Vínculos**, **Anexos** | Imprimir fatura/recibo conforme status |
| Título CP manual | `/financial/titles/payable` | Overlay + `ModuleTabsShell` | **Resumo**, **Baixas**, demais abas espelho CR | *Aluguel audit R25*: quitado pós PIX (R25) → reaberto pós estorno (R26) |
| Título CP comercial | `/financial/titles/payable` | Overlay + `ModuleTabsShell` | **Resumo**, **Baixas 1**, Histórico 2, Vínculos, Anexos | *DEV-1* quitado; hero **Recibo** + **Fatura** + Duplicar; links venda/devolução na listagem |
| Locação | `/commercial/rentals` | Overlay scroll (sem abas) | Andamento físico, Resumo, Locais e opções, Itens | **Enviar** + Cancelar; alerta "Próxima ação sugerida" |
| Venda | `/operation/sales` | Overlay scroll (sem abas) | Dados gerais, Títulos financeiros | Concluído/Cancelado, **Gerar devolução**, Emitir NF-e, Cancelar venda |
| Orçamento | `/commercial/quotations` | Overlay scroll (sem abas) | Dados gerais, Itens (venda/locação/serviço), Valores, Documentos gerados | **Editar**, **Converter**, Imprimir, Cancelar; alerta *"Para converter, complete: …"* |
| Chamado | `/operation/tickets` | Overlay scroll (sem abas) | Responsável, Timeline, Nova ocorrência (+ anexo), Resumo SLA | **Iniciar atendimento**, Aguardando cliente, Cancelar, **Gerar ordem de serviço** — CH-6, rodada 12 |
| Compra | `/operation/purchases` | Overlay + **`ModuleTabsShell`** | **Resumo**, **Itens (n)**, **NF-e** (quando aplicável) | Imprimir compra, Ver NF-e fiscal, transições **Em andamento**/**Confirmada**, Excluir; hint financeiro pendente — PC-1, rodada 13 |
| O.S. | `/operation/service-orders` | Overlay scroll (sem abas) | Dados gerais, Itens | Editar, transições (**Em andamento**, Aguardando peças, Concretizada, Cancelada), Imprimir, Emitir NFS-e, Cancelar O.S. — OS-1, rodada 13 |
| Contrato fiscal | `/fiscal/contracts` | Overlay scroll (sem abas) | Dados do contrato, Cláusulas do modelo | **Imprimir contrato**; link implícito via listagem LOC-* — LOC-ROM-DEMO-001, rodada 14 |
| Reserva (commitment) | `/operation/commitments` | Overlay compacto | Produto/bem + link locação | Clique **Detalhe** → *Locação · Betoneira 400L* + **LOC-2026-001** — rodada 14 |
| Devolução venda | `/operation/returns` | Overlay scroll (sem abas) | Venda origem, Produtos devolvidos, Estorno pagamento | Link **VEN-11**; total R$ 350; AO CONSUMIDOR — **DEV-1**, rodada 20 |
| Vistoria | `/operation/inspections` | Overlay compacto (Detalhe) / modal (Editar) | Retorno, Bem, Data, Situação, Laudo | **BET-400-001**; edit prefilled *Laudo demo: equipamento em bom estado.* — rodada 24 |
| Retorno locação | `/operation/rental-returns` | Overlay compacto | Itens devolvidos | **LOC-ROM-DEMO-001**; Andaime tubo 1× cond. Bom — rodada 21 |

**Nota:** locação, venda, orçamento, chamado, O.S., contrato fiscal e reserva usam seções empilhadas (`ShowSection`) ou painel compacto, não `ModuleTabsShell`. CR, **documento fiscal** e **compra** usam abas. **Baixas** (`/financial/settlements`) = listagem only; detalhe/estorno via show do título CR.

| Doc. fiscal | Rota | Padrão UI | Abas | Hero / CTAs |
|-------------|------|-----------|------|-------------|
| Fatura locação | `/fiscal/documents` | Overlay + `ModuleTabsShell` | Resumo, **Dados Fatura de locação**, Itens | **Ver locação LOC-2026-001** → overlay locação (UX-014 ✅ rodada 13) |
| NFS-e autorizada | `/fiscal/documents` | idem | Resumo, **Dados NFS-e**, Itens | Sem DANFE; **Ver locação** conforme origem |
| NF-e autorizada | `/fiscal/documents` | idem | Resumo, **Dados NF-e**, Itens | **Imprimir DANFE**; **Ver venda VEN-1** → overlay venda |

**Novo documento fiscal:** modal — **1 campo** (`Documento comercial*`) + Cancelar/Continuar.

**Seed demo (rodada 12–13, 18–19):** chamados via `DemoTicketsVolumeSeeder` (**6**). Compras/O.S. via `PurchaseService`/`ServiceOrderService` manual (**5** + **3**). `DemoConstructionRentalSeeder` completo ainda falha (*Saldo insuficiente* / contexto vazio) — registrar como débito infra demo, não UX. **PDV (rodada 18–19):** `DemoCatalogVolumeSeeder` agora seta `pdv_enabled` + `sale_enabled` e espelha saldo quantitativo dos bens serializados disponíveis; antes exigia ajuste manual no tenant demo.

### Rodada 13 — evidências browser

| Fluxo | Registro | Resultado |
|-------|----------|-----------|
| Show compra | PC-1 | Overlay **`ModuleTabsShell`**: abas Resumo / Itens (1) / NF-e; hero Imprimir compra, Ver NF-e fiscal, transições Em andamento/Confirmada, Excluir; fornecedor TechRent; total R$ 100; hint financeiro pendente |
| Show O.S. | OS-1 | Overlay scroll: Dados gerais + Itens (Assistência técnica R$ 50); hero Editar, transições, Imprimir, Emitir NFS-e, Cancelar O.S.; hint financeiro pendente |
| UX-014 fatura | FAT-0001 | CTA **Ver locação LOC-2026-001**; clique abre aba Locações + overlay LOC-2026-001 (R$ 1.050, hero Gerar cobrança) |
| Kanban compras | PC-1…5 | Toggle Kanban → coluna **Em aberto** com 5 cards; card **Mais ações**: Visualizar, Editar, Imprimir DANFE/compra, Excluir |
| Kanban O.S. | OS-1…3 | Toggle Kanban → coluna **Em aberto** com 3 cards |
| Mais ações O.S. | OS-1 linha | Menu colapsado → **Cancelar** (demais ações já inline) |

### Rodada 14 — evidências browser

| Fluxo | Registro | Resultado |
|-------|----------|-----------|
| Mais ações chamado (Kanban) | CH-6 card | **Ver chamado**, **Cancelar chamado** |
| Show contrato fiscal | LOC-ROM-DEMO-001 | Overlay scroll: Dados do contrato + Cláusulas (*Modelo: Contrato Locação Obra*, 3 modelos); hero **Imprimir contrato**; total R$ 10,00; período 07–10/09/2026 |
| Show reserva | LOC-2026-001 / Betoneira | Overlay *Locação · Betoneira 400L (BET-400)* + link locação; listagem 24 regs com chips operacionais |
| Compra aba Resumo | PC-1 | Copy *"Detalhamento completo dos impostos na aba NF-e"*; abas Resumo / Itens (1) / **NF-e** visíveis no hero |

### Rodada 15 — evidências browser

| Fluxo | Registro | Resultado |
|-------|----------|-----------|
| Simulador fiscal | default R$ 1.000 | **7 presets** (Locação privada 2026, Tomador União…); **~8 campos**; **Simular** → seções **Legado**, **Reforma IBS/CBS**, **Retenções e classificação** |
| Compra aba NF-e | PC-1 | Identificação da NF, Totais da NF-e, Impostos por item (*Andaime tubo…* — *Sem impostos relevantes*); link **Ver totais zerados do XML** |
| Transição compra | PC-1 → Em andamento | Toast *"Compra PC-1 atualizada para Em andamento"*; chips **Em aberto** R$ 400 (4) + **Em andamento** R$ 100 (1); hero passa a **Confirmada** |
| PDV balcão | CX01/CX02 | 2 caixas fechadas; CTAs Histórico de turnos, Parametrização, Cadastro de caixas |
| **Bug UX-015** | `/fiscal/contracts` Kanban | Toggle Kanban ou `?view=kanban` → **error boundary** (*Não foi possível abrir esta tela*); tabela/show ok — **corrigido rodada 16** |

### Rodada 16 — evidências browser

| Fluxo | Registro | Resultado |
|-------|----------|-----------|
| Fix UX-015 | `/fiscal/contracts?view=kanban` | Kanban carrega: **Ativo** (4, R$ 2.025), **Finalizado** (5), **Cancelado** (5); sem error boundary |
| Kanban → show | LOC-ROM-DEMO-001 card | Overlay contrato: hero **Imprimir contrato**, Dados + Cláusulas (*Contrato Locação Obra*) |
| Causa raiz | `KanbanCard` | `cardActions={null}` explícito quebrava `actions.length`; normalizado para `[]` |

### Rodada 17 — evidências browser

| Fluxo | Registro | Resultado |
|-------|----------|-----------|
| Transição compra | PC-1 **Em andamento → Confirmada** | Hero **Confirmada**; Kanban atualiza coluna **Confirmada 1 R$ 100**; card `PC-1 · approved` |
| Abrir caixa PDV | CX01 Matriz | Modal **Abrir caixa**: saldo inicial R$ 0 + *Lançar abertura no financeiro*; submit **Abrir caixa e vender** → toast *Caixa aberto*; picker **1 aberto** |
| Terminal PDV | CX01 | Busca produto, qty/preço/desconto, **AO CONSUMIDOR**, operador, atalhos F2–F9; CTAs Aguardar/Cancelar/Finalizar (desabilitados sem itens); **Caixa** / **Voltar aos caixas** |

**Observação menor (não blocker):** após transição Confirmada, overlay da compra manteve botão **Confirmada** no rodapé até fechar — Kanban/listagem já refletiam `approved`.

### Rodada 18 — evidências browser

| Fluxo | Registro | Resultado |
|-------|----------|-----------|
| Lookup PDV | BET-400 | Autocomplete **Betoneira 400L (BET-400) R$ 350,00** após habilitar `pdv_enabled` no demo |
| Pagamento | modal F6 | Forma **Dinheiro**; confirmar **R$ 350,00** → lista pagamentos; **Finalizar venda (F6)** |
| **1ª tentativa finalize** | BET-400 | **500 Ignition** — *Saldo insuficiente para venda* (`StockLedger.php:174`); UX deveria surfacear erro Inertia, não página Laravel |
| **2ª tentativa** (saldo manual) | VEN-11 | Modal **Venda finalizada com sucesso!** · **VEN-11 · R$ 350,00**; CTAs **Iniciar nova venda**, **Recibo**, **Continuar no terminal** |
| Recibo | VEN-11 | Overlay **Recibo — VEN-11** (iframe embed): Obra Fácil, AO CONSUMIDOR, 1× Betoneira R$ 350, Dinheiro; ações **Copiar link**, **PDF**, **Imprimir** |
| Pós-venda | terminal | Carrinho limpo; header caixa **Dinheiro R$ 350,00** |
| Listagem vendas | `/operation/sales` | **VEN-11** 1ª linha; chip **Aprovada R$ 991 (11)** |

### Rodada 19 — evidências browser

| Fluxo | Registro | Resultado |
|-------|----------|-----------|
| **Fix UX-016** | MP-001 saldo 0 | Finalizar venda → banner inline **Saldo insuficiente para venda.** (sem Ignition); modal pagamento permanece; carrinho preservado |
| Teste automatizado | `PdvTest` | `pdv finalize sale retorna erro amigavel quando saldo insuficiente` — redirect + session error `sale` |
| Seed demo | `DemoCatalogVolumeSeeder` | `pdv_enabled` + `sale_enabled` no catálogo; saldo quantitativo espelha bens serializados disponíveis |
| Show venda PDV | **VEN-11** | Overlay: **AO CONSUMIDOR** R$ 350; chip **Financeiro lançado**; hero Concluído/Cancelado + **Gerar devolução**, Emitir NF-e, Cancelar venda; abas Dados gerais + Título **VEN-11 R$ 350** |

### Rodada 20 — evidências browser

| Fluxo | Registro | Resultado |
|-------|----------|-----------|
| Fluxo de caixa | 5 regs | Chips **Provisionado** / **Realizado** / Entradas/Saídas provisionadas / Consolidado; colunas Descrição, Tipo, Valor, Data; **Exportar CSV** |
| Hub relatórios | aba Financeiro | KPIs 17 títulos R$ 5.641; cards Extrato, CP, CR, DRE, Plano de contas…; **Abrir DRE** abre overlay *Relatório* |
| DRE menu | `/financial/reports/dre` | Redirect → report-hub + overlay DRE (UX-013 ✅) |
| Import/export | Parceiros default | Combobox 3 tipos; dropzone CSV; **Baixar modelo**; links export parceiros/produtos/títulos |
| Conciliação | OFX | Dropzone *Arraste o extrato OFX* + **Importar OFX** |
| Boletos | empty | CTAs **Pendente baixa**, **Processar retorno**, **Gerar remessa** (disabled); empty → link **Contas a receber** |
| Assistente IA | `/ai/chat` | 18 ações listadas; 5 conversas recentes; **Abrir assistente** / **Nova conversa** |
| Devolução venda | VEN-11 → **DEV-1** | Picker 11 vendas → form: Betoneira qty 1 R$ 350; estorno **Dinheiro**; toast *Devolução registrada*; listagem 1 reg; show **DEV-1** + link **VEN-11** |
| Retorno locação | picker | *Novo retorno*: busca locação + tabela (1 locação); UX-004 picker tabular ✅ |

### Rodada 21 — evidências browser

| Fluxo | Registro | Resultado |
|-------|----------|-----------|
| Retorno locação submit | **LOC-ROM-DEMO-001** | Picker → form: Depósito Principal, data hoje, **Andaime tubo e coupler** qty 1 cond. **Bom**; **Registrar retorno** → toast *Retorno registrado*; listagem 1 reg |
| Show retorno locação | LOC-ROM-DEMO-001 | Overlay **Retorno — LOC-ROM-DEMO-001**; seção **Itens** |
| Fechar caixa PDV | CX01 | **Caixa** → Operações: saldo esperado R$ 350; **Fechar caixa** valor contado R$ 350 + *Lançar diferença no financeiro* → picker **2 caixas · 0 abertos**; CX01 **Fechado** |
| Histórico turnos | overlay | **2 turnos** (07/09 e 06/09); colunas Situação, Saldo abertura, Abertura |

### Rodada 22 — evidências browser

| Fluxo | Registro | Resultado |
|-------|----------|-----------|
| Construtor listagem | 1 tela | **Nova tela** → Studio aba dedicada; sugestões *Dashboard contratos*, *Equipamentos disponíveis*…; chat + preview vazio |
| Construtor de telas | Nova tela | Hero **Rascunho**; CTAs Desfazer/Refazer/**Salvar**/**Publicar**; toggles Desktop/Tablet/Mobile |
| Conexões | empty | Copy *chaves criptografadas*; **Nova conexão**; cols Nome, URL base, Autenticação, Ativa |
| Webhooks edit | example.com | Overlay **Editar webhook**: URL, Evento *Documento comercial criado*, Segredo opcional, **Ativo** on |
| Perfil | admin | **Dados** (nome+e-mail), **Tokens API** (link gerenciar), **Senha** (3 campos), **Excluir conta** |
| Tipos endereço | 5 regs | Create **2 campos**: Nome + Tipo principal (switch); inline Editar/Excluir |
| Campos obrigatórios | Parceiros | Abas módulo; sub-abas papéis (Lead, Cliente…); grid toggles + **Salvar** |
| Vistorias create | empty | **~4 campos**: Retorno vinculado, Bem seriado, Data, Laudo |

### Rodada 23 — evidências browser

| Fluxo | Registro | Resultado |
|-------|----------|-----------|
| Settings aux | 7 rotas | Classificações (11), Canais (9), Caixas PDV (2), Balanças (empty), Config PDV (form abas), SLA (2), Contas financeiras (3) — create 1–12 campos conforme tabela F1 |
| Transferência estoque | BET-400 qty 1 | Principal → Guarulhos → toast *Transferência registrada*; listagem **1–1 de 1** |
| UX-017 reteste | saldo 0 | Erro inline *Saldo insuficiente na origem* (sem Ignition) |
| Vistoria submit | Retorno LOC-ROM-DEMO-001 + PAT-0001 | **1ª tentativa:** 500 *table returns* (UX-018); **pós-fix:** toast *Vistoria registrada*; linha **BET-400-001**; ações Detalhe/Editar/Excluir |
| Testes automatizados | `InspectionListTest`, `StockAndAssetTest` | 4 passed inspections; transferência com saldo insuficiente retorna erro amigável |
| Settings gerais persistência | TZ UTC → Brasília | **Salvar configurações** → toast *Configurações salvas*; reload mantém **America/Sao_Paulo** |

### Rodada 24 — evidências browser

| Fluxo | Registro | Resultado |
|-------|----------|-----------|
| Logout → login | admin@gestaohub.test | `/login` 2 campos + *Esqueci minha senha*; redirect `/cockpit` (*Boa tarde Junior…*) |
| Forgot-password | admin@gestaohub.test | Banner verde *Enviamos seu link…*; *← Voltar ao login* OK |
| Devoluções Kanban | DEV-1 | `?view=kanban` → coluna **Aprovada** (1 card R$ 350); **Mais ações** → Visualizar/Imprimir/Excluir |
| Show devolução | DEV-1 | Overlay + link **VEN-11** (reteste rodada 20) |
| Vistoria Detalhe | BET-400-001 | Overlay *Vistoria · BET-400-001* |
| Vistoria Editar | BET-400-001 | Modal **Editar vistoria**: retorno, **PAT-0001**, data 07/09, Pendente, laudo demo |
| Filiais | 5 regs | Create **2** campos (CNPJ + Razão social) + switches Matriz/Ativa; Modo avançado colapsado |
| Usuários | 2 regs | Create **4** campos: Nome, E-mail, Senha, Perfil |
| Print layouts | 14 regs | Create **~5** campos; **Designer** → overlay *Padrão — Boleto* (Salvar, Pré-visualizar, Baixar PDF, painel Elementos/Campos) |
| Contas a pagar | DEV-1 | Chip **Pagos** R$ 350 (1); linha com links venda/devolução; create modal **4** campos + Modo avançado |

### Rodada 25 — evidências browser

| Fluxo | Registro | Resultado |
|-------|----------|-----------|
| Depósitos listagem | 5 regs | Create **3** campos (Filial default + Código + Nome); bulk 2 linhas → **Excluir selecionados + Limpar** |
| Formas de pagamento | 6 regs | Create modal **~12** campos (admin denso, esperado) |
| Situações | 97 regs | Chips módulo (Parceiro, Locação 15…); pag. 1–10 de 97; create **~5** + 5 switches |
| CP listagem | Aluguel audit R25 | **1–2 de 2**; chip **Vencem hoje R$ 250 (1)**; inline **Confirmar pagamento** + Editar |
| CP confirmar pagamento | Aluguel audit R25 | Modal imediato; forma **PIX** obrigatória; submit → **Pagos R$ 600 (2)**; **Vencem hoje** zera |
| CP show | Aluguel audit R25 | Overlay **Detalhe do título** (`ModuleTabsShell`) |
| CP create (automação) | modal Novo título | ✅ **R132**: picker ~50 parceiros sem digitar; submit persiste (*Audit R132 CP create*); fix 500 `withholding_amount` |

### Rodada 26 — evidências browser

| Fluxo | Registro | Resultado |
|-------|----------|-----------|
| CP estorno baixa | Aluguel audit R25 | Motivo *Audit R26 estorno teste*; confirmação dupla; toast *Baixa estornada.*; **Pagos** R$ 600 (2)→**R$ 350 (1)**; **Vencem hoje** → **R$ 250 (1)**; listagem recupera **Confirmar pagamento** |
| CP bloqueio comercial | DEV-1 | Baixas: **sem Estornar**; copy origem comercial; baixa *Dinheiro · Caixa Filiais · Confirmação automática à vista* |
| CP create reteste | *Audit R26 create CP* R$ 99,50 | `browser_fill` Descrição + Valor → **Salvar**; modal permanece; listagem **1–2 de 2** inalterada — **2ª falha** automação (R25+R26) |
| Mais ações linha manual | Aluguel audit R25 | **Duplicar título**, **Cancelar título** |
| Mais ações linha quitado | DEV-1 | **Duplicar título**, **Imprimir fatura**, **Imprimir recibo** (sem Cancelar) |
| Mais ações header | toolbar | Confirmar/Cancelar conf. (disabled), Transferências entre contas, Importar extrato/planilha, Exportar pagamentos, Imprimir boletos/carnês (disabled), Agrupar/Cancelar títulos (disabled) |
| Kanban CP | toggle | **Em aberto 1** R$ 250 (*Aluguel audit R25*); **Confirmado 1** R$ 350 (*DEV-1*); cards com **Mais ações** + *Ver na tabela* |

**Estado demo CP pós-R26:** 2 títulos — *Aluguel audit R25* em aberto R$ 250 (vence hoje); *DEV-1* quitado R$ 350 (origem devolução).

### Rodada 27 — evidências browser

| Fluxo | Registro | Resultado |
|-------|----------|-----------|
| CP bulk seleção | 2 em aberto (R25 + R27 dup) | Barra **Baixar selecionados**, **Estornar selecionados**, **Cancelar títulos**, **Limpar** |
| CP bulk seleção mista | 3 linhas (2 aberto + DEV-1) | Barra reduzida: **Baixar selecionados + Limpar** apenas; header **Confirmar pagamentos** habilitado |
| CP duplicar título | Aluguel audit R25 → *Audit R27 dup CP* | Modal **Duplicar título** prefilled (desc/valor/venc); switch *Despesa paga agora* no avançado; submit → toast *Título financeiro criado.*; listagem **1–3 de 3**; chip **Vencem hoje** R$ 250 (1)→**R$ 500 (2)** |
| CP bulk confirmar | R25 + R27 dup · PIX | Modal lote **R$ 500**; toast *Baixas registradas.*; **Pagos R$ 850 (3)**; todas linhas **Quitado** |
| Baixas reteste | `/financial/settlements` | **8 baixas** · total rodapé **R$ 1.668,00**; inclui Audit R27 dup, 2× Aluguel audit R25 (pago+estorno hist.), DEV-1, VEN-11/8/5, Abertura caixa; **Nova baixa** modal **5 campos** (Título*, Conta, Forma*, Valor*, Data*) |
| CP create vazio | — | Não retestado R27; débito R25–R26 permanece (**Novo título** vazio + `browser_fill` não persiste; **Duplicar** prefilled persiste) |

**Estado demo CP pós-R27:** 3 títulos quitados — *Audit R27 dup CP*, *Aluguel audit R25*, *DEV-1* (comercial).

### Rodada 28 — evidências browser

| Fluxo | Registro | Resultado |
|-------|----------|-----------|
| CP bulk estorno | R25 + R27 dup (2 quitados manuais) | Barra completa **Baixar / Estornar / Cancelar / Limpar**; modal lote → **Estornar**; toast *Recebimentos estornados.* (UX-019); chips **Pagos** R$ 850 (3)→**R$ 350 (1)**; **Vencem hoje** → **R$ 500 (2)** |
| CP chip filtro | Vencem hoje | Listagem **1–2 de 2** (só R25 + R27 dup; DEV-1 oculto) |
| CP cancelar título | Audit R27 dup CP | Modal *Cancelar título?* → **Sim, cancelar**; título **permanece** em aberto R$ 250 (UX-020 — guard baixas) |
| CP show pós-estorno | Audit R27 dup CP | `ModuleTabsShell`: hero **Saldo R$ 250 / Vence hoje**; aba **Baixas 1** vs resumo **0 baixas** |
| CP Kanban pós-estorno | toggle | **Em aberto 2** R$ 500 (*R27 dup* + *R25*); **Confirmado 1** R$ 350 (*DEV-1*) |
| CR bulk confirmar | Abertura de caixa + VEN-9 (2 em aberto) | Barra **Baixar selecionados + Limpar**; modal lote **2 título(s) · R$ 148,00** · conta Caixa Filiais · PIX; chips **Recebidos** R$ 468 (3)→**R$ 616 (5)**; **Vencem hoje** R$ 112 (2)→**R$ 12 (1)**; linhas **Quitado** |
| Baixas reteste | `/financial/settlements` | **10 baixas** · total rodapé **R$ 1.816,00** (+R$ 148 vs R27); inclui VEN-9 + Abertura caixa (CR bulk) |
| Fluxo de caixa | `/financial/cash-flow` | **Provisionado 14** (títulos em aberto + realizados); chip **Realizado** **10 lançamentos · R$ 1.816,00** — histórico de baixas mantido pós-estorno CP (2× Aluguel audit R25 no extrato) |
| CR Kanban pós-bulk | toggle | **Em aberto 8**; **Confirmado 5** R$ 616 |

**Estado demo pós-R28**

| Área | Estado |
|------|--------|
| **CP** | 2 em aberto — *Aluguel audit R25* e *Audit R27 dup CP* (R$ 250 cada, vencem hoje); *DEV-1* quitado R$ 350 (comercial). Chips: **Vencem hoje R$ 500 (2)**, **Pagos R$ 350 (1)** |
| **CR** | **Recebidos R$ 616 (5)** incl. Abertura + VEN-9 quitados nesta rodada; **Vencem hoje R$ 12 (1)** |
| **Baixas / fluxo** | 10 baixas · Realizado R$ 1.816 |

### Rodada 29 — evidências browser

| Fluxo | Registro | Resultado |
|-------|----------|-----------|
| CR bulk estorno | Abertura de caixa (1 quitado manual) | Barra **Estornar selecionados**; modal *Estornar confirmações em lote?* → **Estornar**; toast *Recebimentos estornados.*; **Recebidos** R$ 616 (5)→**R$ 516 (4)**; **Vencem hoje** R$ 12 (1)→**R$ 112 (2)**; linha **Saldo R$ 100** + **Confirmar recebimento** |
| CR bulk seleção lote | Abertura + VEN-9 (2 quitados mesma baixa R28) | Barra só **Baixar selecionados + Limpar** (sem Estornar/Cancelar) — diferente de CP com 2 quitados manuais distintos |
| Baixas reteste | `/financial/settlements` | **1–10 de 10** inalterado pós-estorno lote Abertura (VEN-9 permanece quitado) |
| Fluxo caixa Realizado | chip **Realizado** | **10 lançamentos** · **R$ 1.816** (incl. VEN-9 + Abertura da baixa lote R28; estorno Abertura R29 refletido em **Provisionado 14**) |

**Estado demo pós-R29**

| Área | Estado |
|------|--------|
| **CP** | Inalterado pós-R28: R25 + R27 dup em aberto; DEV-1 quitado |
| **CR** | *Abertura de caixa* em aberto R$ 100; *VEN-9* quitado R$ 48; chip **Recebidos R$ 516 (4)** |
| **Baixas / fluxo** | 10 baixas · Realizado R$ 1.816 |

### Rodada 30 — evidências browser

| Fluxo | Registro | Resultado |
|-------|----------|-----------|
| Boletos CNAB | `/financial/boletos` | Empty **0–0**; copy orienta CR + Imprimir boletos; CTAs **Pendente baixa**, **Processar retorno**, **Gerar remessa** (disabled sem seleção CNAB) |
| Conciliação | `/platform/bank-reconciliation` | Dropzone OFX + botão **Importar OFX** |
| DRE menu | `/financial/reports/dre` | Redirect → `/platform/report-hub` + overlay DRE (UX-013 ✅); KPIs **19 títulos · R$ 6.141** · pago **R$ 866** |
| Hub relatórios | `/platform/report-hub` | Aba **Financeiro** · 8 cards (Extrato, CP, CR, DRE…) |
| CP F5 | `/financial/titles/payable` | **1–3 de 3**; chips batem R29 (**Vencem hoje R$ 500 (2)**, **Pagos R$ 350 (1)**) |
| CP Kanban | `?view=kanban` | **Em aberto 2** R$ 500; **Confirmado 1** R$ 350 (DEV-1) |
| CR F5 | `/financial/titles/receivable` | **1–13 de 13**; chips **Recebidos R$ 516 (4)**, **Vencem hoje R$ 112 (2)**, **Vencidos R$ 463 (6)** |
| CR Mais ações header | sem seleção | 10 itens; **Imprimir boletos** / **Imprimir carnês** **disabled** (hint seleção) |
| CR Imprimir boletos | VEN-10 (em aberto R$ 240) | Seleção → habilita; **PrintPreviewModal** título *Boletos* · botões Copiar link/PDF/Imprimir; layout **BOLETO BANCÁRIO** · pagador Civil Sul Ltda · **R$ 240** · linha digitável/nosso número vazios (preview sem CNAB) |
| Boletos pós-print | `/financial/boletos` | Listagem CNAB permanece **0–0** (print ≠ registro `bank_slips`; esperado até remessa) |

**Estado demo pós-R30:** inalterado em títulos/baixas vs R29; nenhuma baixa nova.

### Rodada 31 — evidências browser

| Fluxo | Registro | Resultado |
|-------|----------|-----------|
| Transferência financeira | CR → Mais ações → **Transferências entre contas** | Modal overlay **5 campos** (Conta origem*, Conta destino*, Valor*, Data*, Descrição); defaults Caixa Filiais → Conta Corrente Principal · data hoje; submit **R$ 50** → toast *Transferência registrada com sucesso.*; modal fecha |
| Fluxo caixa reteste | `/financial/cash-flow` | Listagem **1–17 de 17** pós-transfer (+2 lançamentos transferência em 07/09/2026); chip **Realizado** selecionável; totais baixas inalterados (**10 baixas · R$ 1.816**) |

**Estado demo pós-R31**

| Área | Estado |
|------|--------|
| **CP / CR / baixas** | Inalterado vs R29–30 |
| **Transferências** | 1 registro R$ 50 (Caixa Filiais → Conta Corrente Principal) |
| **Fluxo caixa** | +2 lançamentos realizados (transferência) |

### Rodada 32 — evidências browser

| Fluxo | Registro | Resultado |
|-------|----------|-----------|
| CR chip **Vencidos** | 6 títulos em aberto | Filtro **1–6 de 6** · **R$ 463** — VEN-10, VEN-7, VEN-6, VEN-4, VEN-3, VEN-2 (exclui Abertura, VEN-9 quitados, LOC a vencer) |
| Cockpit widget | **Receber — vencidos** R$ 463 (6) | Click **Ver listagem →** abre aba CR com chip **Vencidos** ativo; listagem bate cockpit |
| Representantes | `/partners/representatives` | **1–20 de 20**; Export CSV; Editar/Excluir inline; **Novo representante** overlay **4 campos** (Tipo, Nome, E-mail, Telefone) + **Modo avançado** colapsado — W1 ✅ |
| Avalistas | `/partners/guarantors` | **1–20 de 20**; **Novo avalista** overlay **3 campos** (Nome*, E-mail, Telefone) — sem combobox Tipo (PF implícito); Modo avançado colapsado (CPF/RG no avançado) — W1 ✅ |
| Importação / exportação | `/platform/import-export` | Combobox tipo (Parceiros/Produtos/Títulos); dropzone CSV + **Baixar modelo**; **Importar planilha** disabled sem arquivo; links export parceiros/produtos/títulos |
| Devoluções listagem | `/operation/returns` | **1–1 de 1** — DEV-1; ações Visualizar / Imprimir / Excluir |
| Devoluções Kanban | toggle Kanban | Coluna **Aprovada 1** R$ 350; card DEV-1 · AO CONSUMIDOR · 07/09/2026 |
| Devoluções show | DEV-1 (overlay) | Hero **R$ 350**; venda **VEN-11**; produto Betoneira 400L; seção **Estorno de pagamento** + documentos vinculados |

**Estado demo pós-R32:** inalterado em títulos/baixas/transferências vs R31; nenhuma baixa nova.

**Débito mantido:** bulk devoluções não exercitado (demo só 1 registro — barra bulk indisponível).

### Rodada 33 — evidências browser

| Fluxo | Registro | Resultado |
|-------|----------|-----------|
| CR bulk misto | Abertura (em aberto R$ 100) + VEN-9 (quitado comercial) | Barra só **Baixar selecionados + Limpar** (sem Estornar/Cancelar) — reteste R29 ✅ |
| CR quitado comercial | VEN-9 sozinho (filtro Recebidos) | Barra só **Baixar + Limpar** — títulos de origem comercial não expõem estorno bulk |
| CR 2 quitados comerciais | VEN-9 + VEN-8 | Barra só **Baixar + Limpar** (distintos da regra R29 de mesma baixa lote manual) |
| CR chip **Recebidos** | 4 quitados | Filtro **1–4 de 4** · **R$ 516** — VEN-11, VEN-9, VEN-8, VEN-5 |
| CR em aberto manual | Abertura sozinha | Barra **Baixar + Estornar + Cancelar + Limpar** (manual em aberto mantém ações completas) |
| Cockpit widget | **Pagar — vencem hoje** | **Ver listagem →** abre CP com chip **Vencem hoje** ativo; **1–2 de 2** (R25 + R27 dup R$ 250; DEV-1 quitado oculto) |
| CP **Novo título** | Modal create | **4 campos** visíveis (Parceiro, Descrição, Valor*, Vencimento*) + Modo avançado colapsado; preenchido via `browser_type` (*Audit R33 create CP*, R$ 99,50); **Salvar não persistiu** — modal aberto, listagem **1–3 de 3** inalterada |
| Baixas reteste | `/financial/settlements` | **1–10 de 10** · Realizado **R$ 1.816** — inalterado vs R31 |
| Fluxo caixa reteste | `/financial/cash-flow` | **1–17 de 17** pós-transferência R31; chip **Realizado** disponível |
| Transferências estoque | `/stock/transfers` | **1–1 de 1**; links Saldos/Movimentações; CTA **Transferir** — distinto de transferência financeira (modal CR, sem listagem dedicada) |

**Estado demo pós-R33:** inalterado em títulos/baixas/transferências vs R31–32; tentativa CP create não alterou dados.

**Nota bulk CR:** quitados **comerciais** (VEN-*) nunca exibem **Estornar** no bulk — diferente de quitados manuais estornáveis (Abertura quando quitado). Combinar em aberto + comercial quitado restringe a barra ao mínimo (**Baixar + Limpar**), mesmo padrão de R29 para lote misto.

### Rodada 34 — evidências browser

| Fluxo | Registro | Resultado |
|-------|----------|-----------|
| CP bulk confirmar | R25 + R27 dup · PIX | Modal *Confirmar pagamentos* · **2 título(s) · R$ 500**; toast *Baixas registradas.*; **Pagos** R$ 350 (1)→**R$ 850 (3)**; **Vencem hoje** R$ 500 (2)→**R$ 0 (0)** |
| CP bulk estorno UX-019 | R25 + R27 dup (2 quitados manuais) | Modal *Estornar confirmações em lote?* → **Estornar**; toast **"Recebimentos estornados."** (UX-019 persiste); **Pagos** R$ 850 (3)→**R$ 350 (1)**; **Vencem hoje** →**R$ 500 (2)**; linhas recuperam **Confirmar pagamento** |
| CP cancelar título UX-020 | Audit R27 dup CP | **Mais ações → Cancelar título** → modal → **Sim, cancelar**; título **permanece em aberto** R$ 250 (guard baixas) — reteste ✅ |
| CP duplicar título | R27 dup → *Audit R34 dup CP* | Modal prefilled desc/valor/venc; parceiro vazio (origem sem partner_id); submit **Salvar** → listagem **1–4 de 4**; chip **Vencem hoje** R$ 500 (2)→**R$ 750 (3)** |
| Fornecedores (contexto picker) | `/partners/suppliers` | **1–20 de 25** regs demo; picker CP retornou *Nenhum resultado* para busca textual (automação) — títulos manuais seguem sem parceiro |

**Estado demo pós-R34**

| Área | Estado |
|------|--------|
| **CP** | 4 títulos — R25, R27 dup, **Audit R34 dup CP** em aberto R$ 250 (vencem hoje); DEV-1 quitado R$ 350. Chips: **Vencem hoje R$ 750 (3)**, **Pagos R$ 350 (1)** |
| **CR** | Inalterado vs R33 |
| **Baixas** | **12 regs** (+2 histórico pay lote + estorno R34); Realizado líquido ~R$ 1.816 |

### Rodada 35 — evidências browser

| Fluxo | Registro | Resultado |
|-------|----------|-----------|
| Leads listagem + create | `/partners/leads` | **1–10 de 25**; **Novo lead** overlay **4 campos** (Tipo, Razão social, E-mail, Telefone) + Modo avançado colapsado; inline **Tornar cliente** + Export CSV — W1 ✅ |
| Proprietários listagem + create | `/partners/owners` | **1–10 de 20**; **Novo proprietário** overlay **4 campos** (Tipo PF default, Nome completo, E-mail, Telefone) + Modo avançado colapsado — W1 ✅ |
| Transportadoras listagem + create | `/partners/carriers` | **1–20 de 20**; **Nova transportadora** overlay **4 campos** (Tipo PJ default, Razão social, E-mail, Telefone*) + Modo avançado colapsado — W1 ✅ |
| Baixas reteste pós-R34 | `/financial/settlements` | **1–12 de 12** (+2 histórico vs R33); sem show por linha |

**Estado demo pós-R35:** CP/CR inalterados vs R34; baixas **12** regs.

### Rodada 36 — evidências browser

| Fluxo | Registro | Resultado |
|-------|----------|-----------|
| Fluxo caixa default | `/financial/cash-flow` | **Provisionado** (consolidado default): **1–20 de 21** lançamentos (+4 vs **17** em R31 — movimentações CP bulk R34 + histórico) |
| Fluxo caixa **Realizado** | `?view=realizado` | Chip **Realizado** ativo; **1–12 de 12** · rodapé **R$ 2.316,00** (soma bruta de baixas, incl. pay lote + estorno R34 duplicados no extrato); vs R28 **10 · R$ 1.816** |
| Cockpit aba Geral | `/cockpit` | Prioridades: **Receber vencidos R$ 463 (6)**, **Pagar hoje R$ 750 (3)**, **Receber hoje R$ 112 (2)**; KPIs secundários: Pagar vencidos/7d **R$ 0**; **Locações ativas 3**, **Envios abertos 1**, **Parceiros 189**, **Produtos 51**; gráficos colapsados (14) |
| Cockpit ↔ CP | widget **Pagar hoje** | **R$ 750 (3)** bate chip CP **Vencem hoje**; listagem CP **1–4 de 4** (3 em aberto R$ 250 + DEV-1 quitado) |
| Fornecedores listagem + create | `/partners/suppliers` | **1–10 de 25** (pag. 1/3); **Novo fornecedor** overlay **4 campos** (Tipo PJ, Razão social*, E-mail, Telefone) + Modo avançado colapsado — W1 ✅ |
| Funcionários listagem + create | `/partners/employees` | **1–20 de 20**; **Novo funcionário** overlay **3 campos** (Nome completo*, E-mail, Telefone) + Modo avançado colapsado — W1 ✅ |
| Baixas reteste | `/financial/settlements` | **1–10 de 12** inalterado vs R35; total alinhado ao Realizado fluxo caixa (**12 regs**) |
| CP **Novo título** reteste | *Audit R36 create CP* R$ 99,50 | Modal **4 campos** + Modo avançado; picker parceiro busca *Andaimes Brasil 2* → *Nenhum resultado* (lista exibe parceiros gerais, não filtra fornecedor); **Salvar** → disabled/processando; listagem **1–4 de 4** inalterada — **4ª falha** automação (R25–R26–R33–R36) |

**Estado demo pós-R36:** inalterado vs R34–35 (CP 4 títulos, CR inalterado, baixas **12**).

**Nota fluxo caixa Realizado:** total **R$ 2.316** é soma bruta de todas as linhas de baixa (incl. estornos registrados como movimentação), não saldo líquido caixa (**~R$ 1.816** em R28–35 para baixas ativas).

### Rodada 37 — evidências browser

| Fluxo | Registro | Resultado |
|-------|----------|-----------|
| Clientes listagem + create | `/partners/clients` | **1–20 de 40** (2 págs); **Novo cliente** overlay **4 campos** (Tipo PJ, Razão social*, E-mail, Telefone) + Modo avançado colapsado — W1 ✅ |
| CR listagem F5 | `/financial/titles/receivable` | **1–10 de 13**; chips **Vencidos R$ 463 (6)**, **Vencem hoje R$ 112 (2)**, **A vencer R$ 1.050 (1)**, **Recebidos R$ 516 (4)** |
| CR chip **A vencer** | URL `?summary_card=upcoming&view=table` | Filtro **1–1 de 1** · **LOC-2026-001** · Silva Locações · saldo **R$ 1.050** — bate chip ✅ |
| CR chip **Vencem hoje** | URL `?summary_card=due_today&view=table` | Filtro **1–2 de 2** · *Abertura de caixa* **R$ 100** + *Venda VEN-1* **R$ 12** — bate chip **R$ 112 (2)** ✅ |
| Cockpit drill-down | widget **Receber hoje** | Clique **Ver listagem →** **não navegou** (mesmo comportamento R32–36); workaround: URL `?summary_card=due_today` |
| Locações listagem | `/commercial/rentals` | **1–10 de 25**; chip **Ativo R$ 2.015 (3)** |
| Locações chip **Ativo** | clique chip (~1–2s Inertia) | Listagem **1–3 de 3** — **LOC-2**, **LOC-3**, **LOC-2026-001** — bate cockpit **Locações ativas 3** ✅ |
| Envios listagem | `/operation/shipments` | **1–1 de 1**; chip **Enviado 1**; registro **LOC-ROM-DEMO-001** — bate cockpit **Envios abertos 1** ✅ |

**Estado demo pós-R37:** inalterado vs R36 (CP 4 títulos, CR inalterado, baixas **12**).

**Nota chips Inertia:** clique em chip pode demorar ~1–2s para filtrar listagem; URL direta com `summary_card=` é mais confiável na automação browser.

### Rodada 38 — evidências browser

| Fluxo | Registro | Resultado |
|-------|----------|-----------|
| Produtos listagem + create | `/products` | **1–20 de 31** (2 págs); Export CSV; **Novo produto** overlay **3 campos** visíveis (Nome*, Grupo/Categoria, Código/SKU) + **Modo avançado** colapsado — W1 ✅ |
| CR **calendário** | `?view=calendar` | Toggle **Ver listagem** ↔ calendário; setembro/2026 — dia **7 → 2** (Vencem hoje), dias **1–6** com 1 título cada — coerente com chips F5 ✅ |
| Cockpit drill-down operacional | Parceiros / Produtos / Locações ativas | Clique **Ver listagem →** nos KPIs secundários **não navegou** na automação; financeiro **Pagar hoje** e **Receber vencidos** funcionam (R32–33) |
| Cockpit **Abrir lista** | card **Receber — hoje** | Clique **Abrir lista** **não navegou** (URL permanece `/cockpit`) — mesmo padrão **Ver listagem →** |
| Cockpit drill-down URL | `/cockpit/drilldown/receivable_due_today` | Carrega partial Inertia no Cockpit (URL muda); painel drill-down **não abre listagem CR** na automação browser |
| Locações TQL ativas | `?tql=status+%3D+%22active%22` | **1–3 de 3** + badge **Filtrar 1** — LOC-2, LOC-3, LOC-2026-001 — equivalente cockpit **Locações ativas 3** ✅ |
| CP **Novo título** reteste | *Audit R38 create CP* R$ 88,88 | Modal **4 campos** + Modo avançado; **Salvar** processou e modal fechou; listagem **1–4 de 4** inalterada — **5ª falha** automação (R25–R26–R33–R36–R38); **Duplicar** continua OK |
| Unidades rota errada | `/settings/units`, `/product-units` | **404**; rota correta: **`/settings/product-units`** (`settings.product-units.index`) |
| Teste automatizado | `CockpitDrilldownTest` | **6 passed** (66 assertions) — drill-down backend OK; falha é só automação browser no clique |

**Observação contagem Produtos 51:** cockpit usa `Product::query()->count()` (produtos **+** serviços); listagem `/products` filtra `catalogProducts()` (`is_service=false` → **31**). Confirmado em R39: `/services` **20** regs → **31+20=51** ✅. **Parceiros 189** ≈ soma de todos os papéis (não só clientes).

**Estado demo pós-R38:** inalterado vs R37 (CP 4 títulos, CR inalterado, baixas **12**).

### Rodada 39 — evidências browser

| Fluxo | Registro | Resultado |
|-------|----------|-----------|
| Unidades listagem + create | `/settings/product-units` | **1–10 de 17** (2 págs); **Nova unidade** overlay **2 campos** (Código*, Nome*) — inline CRUD ✅ |
| Etiquetas listagem | `/settings/product-labels` | **1–3 de 3**; ações **Designer**, **Imprimir**, **Editar**; CTA **Assistente de etiquetas** |
| Serviços listagem + create | `/services` | **1–10 de 20** (2 págs); Export CSV; **Novo serviço** overlay **2 campos** visíveis (Nome*, Unidade) + **Modo avançado** colapsado — W1 ✅ |
| Serviços ↔ cockpit Produtos | contagem | **20 serviços + 31 produtos = 51** — explica KPI cockpit **Produtos 51** vs `/products` **31** |
| Posição estoque | `/stock` | **1–16 de 16**; chips depósito **Principal 1.025** + **Guarulhos 1**; CTAs **Ajuste**, **Transferir**, link **Movimentações** |
| Estoque rota errada | `/stock/balances` | **404**; rota correta: **`/stock`** (`stock.index` — Posição de estoque) |
| Devoluções venda | `/operation/returns` | **1–1 de 1** · **DEV-1**; toggle Tabela/Kanban; **bulk indisponível** (seed só 1 reg) |

**Estado demo pós-R39:** inalterado vs R38.

### Rodada 40 — evidências browser

| Fluxo | Registro | Resultado |
|-------|----------|-----------|
| Tabelas de preço listagem + create | `/commercial/price-tables` | **1–5 de 5**; link nome abre show; **Nova tabela** overlay **3 campos** visíveis (Nome*, Válida de, Válida até) + **Modo avançado** colapsado — W1 ✅ |
| Atividades de serviço listagem + create | `/fiscal/service-activities` | **1–2 de 2**; **Nova atividade** overlay **~8 campos** fiscais visíveis (Código LC 116, Descrição*, Alíquota ISS, Exigibilidade, IBGE, cTribMun, NBS, Ativo) — form fiscal denso, **fora meta W1** |
| Movimentações estoque listagem + drill-down | `/stock/movements` | **1–20 de 40** (4 págs); link **← Voltar aos saldos**; clique linha → painel **Movimentação — Betoneira 400L** (07/09/2026 transferência entrada) — reteste UX-012 ✅ |
| Filiais listagem + create | `/branches` | **1–5 de 5**; **Nova filial** overlay **2 campos** visíveis (CNPJ, Razão social*) + **Modo avançado** colapsado — W2 ✅ |
| Depósitos listagem + create | `/settings/warehouses` | **1–5 de 5**; **Novo depósito** overlay **3 campos** (Filial*, Código*, Nome*) — W2 ✅ |

**Estado demo pós-R40:** inalterado vs R39.

### Rodada 41 — evidências browser

| Fluxo | Registro | Resultado |
|-------|----------|-----------|
| Disponibilidade listagem | `/availability` | **1–20 de 31**; período consultado **07–20/09/2026**; filtro depósito; presets 7/14/30 dias |
| Disponibilidade calendário | toggle **Ver calendário** | Setembro/2026; clique dia **7/09** → painel lateral **20 produtos**; chips resumo **12 livres**, **2 indisponíveis**, **6 em risco** |
| Disponibilidade UX-009 reteste | listagem + `rent_start`/`rent_end` | Sem período de locação: **sem** botões Locar; com **Locação 07/09–14/09**: coluna **Locar** em cada linha + **Nova locação neste período**; clique **Locar** (Betoneira 400L) → `/commercial/rentals` + overlay **Nova locação** com produto prefilled ✅ |
| Disponibilidade UX-009 calendário | painel do dia | CTAs **Locar/Reservar** **não visíveis** na automação sem período de locação aplicado (mesmo padrão listagem) |
| Orçamentos listagem | `/commercial/quotations` | **1–10 de 25**; chips **Em aberto R$ 8.313 (24)**, **Pendente R$ 350 (1)**; toggle Tabela/Kanban (colunas Em aberto, Pendente) |
| Orçamento create | `/commercial/quotations/create` | Overlay no index; **1 campo visível** (Cliente*) + **Modo avançado** colapsado — W3 ✅; próximo código **ORC-26** |
| Orçamentos quirk Kanban | **Novo orçamento** na view Kanban | Alterna view em vez de abrir modal — workaround: URL `/create` ou view **Tabela** |
| Retornos locação listagem | `/operation/rental-returns` | **1–1 de 1** · **LOC-ROM-DEMO-001**; Tabela/Kanban |
| Retorno locação create | `/operation/rental-returns/create` | Overlay picker **Nenhuma locação com itens em posse** (demo sem locação elegível para novo retorno) |
| Grupos tributários | `/fiscal/tax-groups` | **1–3 de 3**; **Novo grupo** abre modal inline; GET `/fiscal/tax-groups/create` → **405 MethodNotAllowed** |
| NCM | `/fiscal/ncms` | **0–0 de 0**; empty *Nenhum NCM cadastrado*; CTAs **Sincronizar NCMs**, **Novo NCM** |

**Estado demo pós-R41:** inalterado vs R40.

### Rodada 42 — evidências browser

| Fluxo | Registro | Resultado |
|-------|----------|-----------|
| CR chip Recebidos | `/financial/titles/receivable?summary_card=received` | **1–4 de 4** · VEN-11, VEN-9, VEN-8, VEN-5 · total **R$ 516** ✅ |
| CR bulk 2 quitados comerciais | VEN-9 + VEN-8 selecionados | Barra só **Baixar selecionados + Limpar** (sem Estornar) ✅ — reteste R33 |
| CR bulk manual em aberto | título **Abertura** sozinho | Barra **Baixar + Estornar + Cancelar + Limpar** ✅ |
| CR bulk misto | Abertura + VEN-9 (aberto + quitado comercial) | Barra só **Baixar + Limpar** ✅ — reteste R33 confirmado |
| CR bulk 2 quitados mesma baixa | — | **Não recriado** — demo alterado desde R29; regra R29 permanece válida |
| Reservas listagem | `/operation/commitments` | **1–10 de 24** (3 págs); chips **Ativos 19**, **Aguardando alocação 19**, **Dependentes de retorno 1**, **Concluídos 5**; subtítulo *Compromissos operacionais gerados pelas locações…* |
| Reserva show | clique **LOC-2026-001** (link locação) | Overlay **Locação · Betoneira 400L (BET-400)** · LOC-2026-001 · Silva Locações · *Sem S/N (aguardando alocação)* · período 07/09–07/10/2026 ✅; botão **Detalhe** falha na automação por ref (workaround: link LOC) |
| Naturezas listagem | `/fiscal/operation-natures` | **1–5 de 5**; inline Editar/Excluir |
| Natureza create | **Nova natureza** (JS click) | Modal **Nova natureza de operação** · **~5 campos** 1º paint: Nome*, Grupo tributário, Padrão, Direção, CFOP interno + seção CFOP interestadual/Ativo abaixo |
| ICMS interestadual listagem | `/fiscal/interstate-rates` | **1–10 de 15**; colunas Origem, Destino, Alíquota (%), Situação; CTAs **Sincronizar catálogo**, **Nova alíquota** |
| ICMS create | `?_modal=create` | Modal **Nova alíquota interestadual** · **4 campos**: UF origem*, UF destino*, Alíquota (%)*, switch **Ativo** |
| CP listagem | `/financial/titles/payable` | **1–4 de 4**; chips **Vencem hoje R$ 750 (3)**, **Pagos R$ 350 (1)** |
| CP create reteste R42 | `?_modal=create` | Modal **Novo título financeiro** · **4 campos** visíveis (Parceiro, Descrição, Valor*, Vencimento* prefilled hoje) + **Modo avançado** colapsado; `browser_fill` preenche Descrição/Valor; **Salvar** não fecha modal na automação (submit incompleto); GET `/financial/titles/payable/create` → **404**; workaround conhecido: **Duplicar** |

**Quirks automação R42:** CTAs inline fiscal (Nova natureza/Nova alíquota/Novo título) às vezes exigem `?_modal=create` ou click JS; reserva **Detalhe** menos confiável que link **LOC-xxxx**.

**Estado demo pós-R42:** inalterado vs R41 (nenhuma mutação persistida — bulk pay/estorno não executado; CP create submit não concluiu).

### Rodada 43 — evidências browser

| Fluxo | Registro | Resultado |
|-------|----------|-----------|
| Modelos contrato listagem | `/fiscal/contract-templates` | **1–3 de 3**; colunas Nome, Tipo, Ativo; inline Editar/Excluir; bulk **Excluir selecionados** |
| Modelo contrato create | `?_modal=create` | Modal **Novo modelo de contrato** · **3 campos**: Nome*, Tipo (Locação default), Conteúdo (textarea) |
| Reserva chip Dependentes | `/operation/commitments` chip **Dependentes de retorno 1** | Após reload Inertia: lista filtra para **1 registro** · **LOC-OP012** (Andaime reserva demo) ✅ |
| Cockpit drill-down JS | widget **Locações ativas 3 Ver listagem →** | JS click no botão pai → `/commercial/rentals` ✅ |
| Cockpit drill-down JS | widget **Receber — vencidos Ver listagem →** | JS click → `/financial/titles/receivable` (chip Vencidos visível) ✅ |
| Cockpit quirk automação | `browser_click` em **Ver listagem →** / **Abrir lista** | Falha em rodadas anteriores; **workaround R43:** click JS no `<button>` pai (texto completo do widget) |
| Contratos Kanban reteste | `/fiscal/contracts?view=kanban` | **Ativo 3** (LOC-2, LOC-3, LOC-2026-001) · **Finalizado 6** · **Cancelado 5**; sem error boundary UX-015 ✅ |
| Orçamentos Kanban | `/commercial/quotations?view=kanban` | **Em aberto 24** R$ 8.313 + **Pendente 1** ORC-2026-001 R$ 350; **Carregar mais (4)**; cards com **Mais ações** |
| Drag Kanban | orçamentos + contratos | **Não implementado** — cards sem `data-rbd-draggable-id`/DnD; gap produto confirmado R43 |
| Simulador fiscal reteste | `/fiscal/simulator` | Defaults R$ 1.000 + grupo *Locação equipamentos móveis*; **Simular** → **ICMS (0%)** + painéis resultado ✅ |

**Estado demo pós-R43:** inalterado vs R42.

### Rodada 44 — evidências browser

| Fluxo | Registro | Resultado |
|-------|----------|-----------|
| Retenções relatório | `/fiscal/reports/withholdings` | Título *Relatório de retenções* · subtítulo IN 1234/PCR/ISS · **Total retido: R$ 0,00** · tabela empty *Nenhuma retenção no período*; overlay/modal com **Fechar** |
| Cockpit **Abrir lista** JS | card **Pagar — hoje R$ 750 (3) Abrir lista** | JS click no botão pai → `/financial/titles/payable` com chip **Vencem hoje R$ 750 (3)** ativo · **1–3 de 3** (Audit R34 dup CP, Audit R27 dup CP, Aluguel audit R25) ✅ — reteste complementa R43 **Ver listagem →** |
| Cotações compra listagem + create | `/operation/purchase-quotes?_modal=create` | **0–0 de 0** empty; modal **Nova cotação de compra** · próximo código **COT-1** · **3 campos** visíveis (Fornecedor*, Produto, Qtd.) + **Modo avançado** colapsado — W4 ✅ |
| Calendário faturamento | `/fiscal/billing/calendar` → `/fiscal/billing` | View **Calendário** setembro/2026; chips todos **R$ 0,00 (0)**; CTAs **Hoje**, **Ver listagem**, **Processar faturamento** |
| Plano de contas reteste UX-001 | `/settings/chart-of-accounts` | **1–10 de 15** (2 págs); **Nova conta**; bulk **Excluir selecionados**; sem error boundary ✅ |
| CR estado Abertura pós-R29 | listagem geral `/financial/titles/receivable` | **Abertura de caixa** **em aberto** · Saldo **R$ 100** + **Confirmar recebimento** (estorno R29 persiste) — confirma cenário bulk **2 quitados mesma baixa lote manual** **não recriável** sem novo pagamento+lote |
| Devoluções bulk reteste | `/operation/returns` | **1–1 de 1** · **DEV-1**; toggle Tabela/Kanban; **sem barra bulk** (seed insuficiente) |
| Baixas reteste | `/financial/settlements` | **1–12 de 12** — inalterado |

**Quirks automação R44:** seleção bulk CR via JS em checkbox às vezes não dispara barra (preferir `browser_click` nos refs e2xx); rota `/fiscal/billing/calendar` redireciona para index com view calendário.

**Estado demo pós-R44:** inalterado vs R43 (nenhuma mutação persistida).

### Rodada 45 — evidências browser

| Fluxo | Registro | Resultado |
|-------|----------|-----------|
| Centros de custo listagem | `/settings/cost-centers` | **1–4 de 4**; colunas **Código**, **Nome**, **Ativo**; busca *código ou nome*; inline **Editar** (sem bulk) |
| Centro de custo create | `?_modal=create` | Modal **Novo centro de custo** · **2 campos**: Código*, Nome* |
| Compras listagem | `/operation/purchases` | **1–5 de 5**; chips **Em aberto R$ 400 (4)**, **Em andamento R$ 100 (1)**, **Confirmada R$ 0 (0)** — PC-1 não permanece *approved* (demo mudou desde R13) |
| Compras Kanban | `?view=kanban` | Coluna **Em aberto 4** (PC-2…PC-5 draft R$ 100) + **Em andamento 1** (PC-1 pending); sem coluna Confirmada populada |
| Compra create | `?_modal=create` | Overlay **Nova compra** · próximo **PC-6**; fornecedor **Andaimes Brasil 2** + item **Andaime reserva demo** qty 1; seções colapsadas Transporte/Pagamento/Anexos/Observações; CTA **Registrar compra** |
| Fluxo de caixa Provisionado | `/financial/cash-flow` | **1–20 de 21**; abas **Provisionado** / **Realizado**; chips Entradas/Saídas provisionadas, Consolidado; **Exportar CSV** |
| Fluxo de caixa Realizado | `?view=realizado` | Chip **Realizado** ativo; **1–10 de 12** lançamentos (2 págs) — alinhado R36 (**12 regs · R$ 2.316** bruto) |
| Boletos CNAB | `/financial/boletos` | Empty **0–0 de 0**; CTAs **Pendente baixa**, **Processar retorno**; **Gerar remessa** disabled; link **Contas a receber** |
| Hub relatórios | `/platform/report-hub` aba Financeiro | KPIs **20 títulos · R$ 6.391** / pago **R$ 866**; **8 cards** (Extrato, CP, CR, Centro custos, Comissão, DRE, Plano contas, Contas bancárias) |
| Conciliação | `/platform/bank-reconciliation` | Dropzone OFX + **Importar OFX** — reteste R30 ✅ |
| CR chip Vencidos | `?summary_card=overdue` | **1–6 de 6** · **R$ 463** — VEN-10, VEN-7, VEN-6, VEN-4, VEN-3, VEN-2 ✅ |
| Cockpit **Abrir lista** JS | card **Receber — vencidos R$ 463 (6)** | JS click no `<button>` pai → `/financial/titles/receivable` chip **Vencidos** ativo · **1–6 de 6** ✅ |
| Cockpit **Abrir lista** JS | card **Receber — hoje R$ 112 (2)** | JS click → CR chip **Vencem hoje** · **1–2 de 2** (*Abertura de caixa* R$ 100 + *Venda VEN-1* R$ 12) ✅ |
| Importação / exportação | `/platform/import-export` | Combobox **Parceiros/Produtos/Títulos**; dropzone CSV; **Baixar modelo**; **Importar planilha** disabled sem arquivo; links export parceiros/produtos/títulos — reteste R32 ✅ |
| Drilldown URL errada | `/cockpit/drilldown/receivable-overdue` | **404**; scope correto: **`receivable_overdue`** (underscore, ver `CockpitDrilldownService`) |

**Quirks automação R45:** navegações browser paralelas se sobrepõem — executar sequencial; rota boletos errada `/platform/bank-slips` → **404** (correta: `/financial/boletos`); **Abrir lista** e **Ver listagem →** exigem JS click no botão pai (não `browser_click` no texto interno).

**Estado demo pós-R45:** inalterado vs R44 (nenhuma mutação persistida — create compra PC-6 não submetido).

### Rodada 46 — evidências browser

| Fluxo | Registro | Resultado |
|-------|----------|-----------|
| Vendas listagem | `/operation/sales` | **1–11 de 11**; chip **Aprovada R$ 991 (11)**; demais colunas zeradas |
| Venda create | `?_modal=create` | Overlay **Nova venda** · **Data emissão** + **Cliente*** + **Modo avançado** colapsado; seções Transporte/Pagamento/Compra pública colapsadas |
| Vendas Kanban | `?view=kanban` | Coluna **Aprovada 11 · R$ 991**; cards com **nome do cliente** (AO CONSUMIDOR, Urban Norte…) — UX-011 ✅; **Mais ações** → Ver venda, Cancelar |
| Show VEN-11 | Kanban **Ver venda** | Overlay **Detalhe da venda** · **AO CONSUMIDOR** R$ 350 · chip **Financeiro lançado** · hero **Concluído/Cancelado** + **Gerar devolução**, Emitir NF-e, Cancelar venda |
| Chamados listagem | `/operation/tickets` | **1–6 de 6**; chips SLA **Abertos 6**; Aguardando/Em risco/Violados **0** |
| Chamado create | `?_modal=create` | **Novo chamado** · **4 campos**: Filial*, Cliente*, Assunto*, Descrição + Modo avançado colapsado |
| Chamados Kanban | `?view=kanban` | Coluna **Aberto 6**; cards CH-1…CH-6 · Silva Locações Ltda · *Baixa (P4)* · badge **Em risco** no card (≠ chip listagem *Em risco 0*) |
| Show CH-6 | listagem **Ver chamado** | Overlay **CH-6** · *Betoneira parou na obra* · hero **Iniciar atendimento**, Aguardando cliente, Cancelar, **Gerar ordem de serviço** · SLA 1ª resposta 09/09 + resolução 23/09 · timeline vazia |
| Tributações listagem | `/fiscal/tax-groups` | **1–3 de 3** (Locação equipamentos móveis, Simples Nacional, Tributação padrão); bulk + inline Editar/Excluir |
| Tributação edit | **Editar** *Tributação padrão* | Modal **fullscreen** · abas **Dados**, ICMS, IPI, PIS, COFINS, IBS/CBS, Estados · Nome/Padrão/Ativo/Descrição prefilled · **Simulador fiscal** link |
| Documentos fiscais | `/fiscal/documents` | **1–20 de 21**; chips **Rascunho R$ 5.150 (11)**, **Emitida R$ 3.150 (3)**, **Autorizado R$ 2.383,90 (7)**; **Importar XML** + **Novo documento** |
| Campos extras | `/settings/custom-fields` | Empty **Nenhum campo extra** · CTAs **Novo campo** (demo sem defs cadastradas) |
| Origens de parceiro | `/settings/partner-origins` | **1–10 de 10**; inline Editar/Excluir; bulk seleção; **Nova origem** |
| Cockpit **Ver listagem →** JS | card **Envios abertos 1** | JS click no `<button>` pai → `/operation/shipments` · **1–1 de 1** · chip **Enviado 1** (*LOC-ROM-DEMO-001*) ✅ bate cockpit |

**Quirks automação R46:** clique no card Kanban chamado não abre show (só foco); usar **Ver chamado** inline ou **Mais ações**; tributação **Editar** abre modal após ~1s (Inertia partial reload); badge *Em risco* no card Kanban ≠ contagem chip listagem.

**Estado demo pós-R46:** inalterado vs R45 (nenhuma mutação persistida).

### Rodada 47 — evidências browser

| Fluxo | Registro | Resultado |
|-------|----------|-----------|
| Cockpit **Parceiros 189** JS | card **Ver listagem →** | JS click no `<button>` pai → `/partners/clients` · **1–20 de 40** (KPI 189 = todos os papéis; listagem filtra só clientes) ✅ |
| Cockpit **Produtos 51** JS | card **Ver listagem →** | JS click → `/products` · **1–20 de 31** (KPI 51 = produtos + serviços; ver nota R39) ✅ |
| Orçamentos Kanban | `/commercial/quotations?view=kanban` | Coluna **Em aberto 24 · R$ 8.313** + **Pendente 1** (ORC-2026-001 · Silva Locações · R$ 350); cards com nome do cliente |
| Show ORC-2026-001 | clique card (delay ~1s) | Overlay **ORC-2026-001** · Silva Locações · R$ 350 · *Válido até 22/09/2026* · hero **Converter**, Imprimir, Cancelar · *Vira pedido de venda* · 1 item |
| Doc fiscal show | chip **Autorizado** → **Visualizar** | Overlay **STUB-NFS-0001** · Silva Locações · R$ 100 · abas **Resumo**, Dados NFS-e, Itens · link **Ver locação LOC-OP012** |
| Tipos de contato | `/settings/contact-types` | **1–5 de 5**; **Novo tipo de contato** → modal **Nome*** + Cancelar/Adicionar |
| Campos extras create | `/settings/custom-fields` | Empty **Nenhum campo extra**; **Novo campo** → modal Módulo/Escopo/Tipo/Chave/Rótulo/Grupo/Ordem + toggle Ativo |
| Tabelas de preço show | `/commercial/price-tables` | **1–5 de 5**; clique **Tabela Padrão 2026** → modal **fullscreen** **Editar tabela de preço** · grid **50 produto(s)** com SKU (BET-400, MP-001…) · busca *Busque por SKU ou nome* |
| Rota errada price-tables | `/products/price-tables` | **405 MethodNotAllowedHttpException** — rota correta: **`/commercial/price-tables`** |
| Cockpit aba **Comercial** | `/cockpit` | Widgets **Orçamentos abertos 25**, Propostas 0, Negociações 0; gráficos funil/pipeline (lazy load *Carregando indicadores…* ~1s) |
| Cockpit aba **Financeiro** | `/cockpit` | 8 chips CR/CP (**Receber vencidos R$ 463/6**, **Receber hoje R$ 112/2**, **Receber a vencer R$ 1.050/1**, Recebidos R$ 516/4; CP espelhado); gráficos aging/baixas |
| Cockpit aba **Operação** | `/cockpit` | **Envios abertos 1**, **Retornos abertos 1**, **Vistorias pendentes 1**; gráficos envios/retornos/vistorias |
| Etiquetas designer | `/settings/product-labels` | **1–3 de 3**; **Designer** → **Studio de etiquetas** *A4 genérico 2×5* · elementos Texto/Código de barras/QR/Imagem/Linha/Retângulo · **Salvar layout**, Pré-visualizar, PDF |

**Quirks automação R47:** card Kanban orçamento abre show após delay (~1s), não no 1º clique; **Mais ações** com overlay aberto pode interceptar clique (fechar show ou usar card); abas cockpit secundárias carregam widgets via fetch assíncrono (*Carregando indicadores…*).

**Estado demo pós-R47:** inalterado vs R46 (nenhuma mutação persistida — modals create fechados sem submit).

### Rodada 48 — evidências browser

| Fluxo | Registro | Resultado |
|-------|----------|-----------|
| Cockpit **Retornos abertos 1** JS | aba Operação | JS click → `/operation/rental-returns` · **1–1 de 1** · **LOC-ROM-DEMO-001** ✅ |
| Cockpit **Vistorias pendentes 1** JS | aba Operação | JS click → `/operation/inspections` · **1–1 de 1** · **BET-400-001** ✅ |
| Cockpit aba **Locações** | `/cockpit` | Widgets **Ativas 3**, **Vencendo (7 dias) 1**, Parcialmente enviadas 5, Parcialmente retornadas 5; gráficos ativas/vencimentos/top produtos |
| Cockpit **Ativas 3** JS | aba Locações | JS click → `/commercial/rentals` · chip **Ativo R$ 2.015 (3)** · **1–3 de 3** (bate KPI cockpit) ✅ |
| Cockpit aba **Vendas** | `/cockpit` | **Vendas hoje R$ 362/2**, **Vendas no mês R$ 593/8**, Pendentes aprovação 0, **Devoluções em aberto 1** |
| Envio show | LOC-ROM-DEMO-001 | **Detalhe** overlay · **Envio — LOC-ROM-DEMO-001** · item **Andaime tubo e coupler (AND-M2) — 1** · Imprimir |
| Locação show | LOC-2026-001 | Overlay · **Silva Locações** · R$ **1.050** · chip **Ativo** · hero **Gerar cobrança (1)** · diagrama andamento físico (Contratado→Enviado→Em posse→Retornado→Liberado) |
| Print layouts designer | `/settings/print-layouts` | **1–14 de 14**; **Designer** (1ª linha) → overlay **Padrão — Boleto** · paleta **Campo KV** + abas Elementos/Tabelas/Campos · **Pré-visualizar**, **Salvar**, Fechar |

**Estado demo pós-R48:** inalterado vs R47 (designer/layout fechado sem Salvar).

### Rodada 49 — evidências browser

| Fluxo | Registro | Resultado |
|-------|----------|-----------|
| Cockpit **Devoluções em aberto 1** JS | aba Vendas | JS click → `/operation/returns` Kanban · coluna **Aprovada 1 · R$ 350** · card **DEV-1** ✅ |
| Cockpit aba **Estoque** | `/cockpit` | Widgets **Saldo zerado/negativo 1**, Com reserva 0, **Movimentações (7 dias) 40**; gráficos saldo/reservas/movimentações (lazy load ~2s) |
| Cockpit aba **Fiscal** | `/cockpit` | **NF pendente emissão 11**, **Ciclos a faturar 3**, Vencendo no mês 0 |
| Cockpit aba **Atendimentos** | `/cockpit` | **Chamados abertos 6**, **SLA em risco 0**, **Aguardando encerramento 0** — *R49 leu widget stale "Pedidos 5" (aba Compras)* |
| Cockpit aba **Ordens de serviço** | `/cockpit` | Vencidas/Hoje/Amanhã/Futuras **0**; **Sem prazo 3**; prioridades Baixa→Muito urgente **0** |
| Cockpit aba **Compras** | `/cockpit` | Cotações abertas **0**, **Pedidos em aberto 5** |
| Cockpit **Chamados abertos 6** JS | aba Atendimentos | JS click → `/operation/tickets` · **1–6 de 6** · chip **Abertos (6)** ✅ |
| Cockpit **NF pendente emissão 11** JS | aba Fiscal | JS click → `/fiscal/documents` · chip **Rascunho R$ 5.150 (11)** · **1–10 de 11** ✅ |
| Cockpit **Ciclos a faturar 3** JS | aba Fiscal | JS click → `/fiscal/billing` · calendário **Setembro/2026** ✅ |
| Cockpit **Saldo zerado/negativo 1** JS | aba Estoque | JS click → `/stock` · **1–16 de 16** (sem chip/filtro; **MP-001** saldo 0 visível na lista) — KPI 1 ≠ listagem filtrada ⚠️ |
| Cockpit **Pedidos em aberto 5** JS | aba Compras | JS click → `/operation/purchases` Kanban · chip **Em aberto** · cards **PC-1…PC-5** (5) ✅ |
| Show **DEV-1** | Kanban devoluções | Overlay **Devolução — DEV-1** · **Aprovada** · AO CONSUMIDOR · R$ **350** · link **VEN-11** |
| O.S. Kanban | `/operation/service-orders` | Coluna **Em aberto 3 · R$ 150** · cards **OS-1/2/3** |
| Show **OS-1** | clique card (delay) | Overlay **OS-1** · R$ **50** · *Financeiro pendente* · hero **Editar** · chips status (Em andamento, Aguardando peças…) · **Imprimir**, **Emitir NFS-e**, Cancelar O.S. · cliente **Silva Locações** · tipo **Manutenção corretiva** · item **Assistência técnica R$ 50** |

**Quirks automação R49:** drill-down cockpit → tickets demora ~3s até URL mudar; widgets de abas anteriores permanecem no DOM (filtrar por contexto da aba ativa); card Kanban O.S./devolução abre show após delay ou via **Mais ações**.

**Estado demo pós-R49:** inalterado vs R48 (nenhuma mutação persistida).

### Rodada 50 — evidências browser

| Fluxo | Registro | Resultado |
|-------|----------|-----------|
| Cockpit **Movimentações (7 dias) 40** JS | aba Estoque | JS click → `/stock/movements` · **1–20 de 40** (bate KPI cockpit) ✅ |
| Movimentação painel | clique linha Betoneira Entrada | Painel **Movimentação — Betoneira 400L** · POOL Venda · TIPO Entrada · Depósito Principal · CTA **Ver origem** (UX-012 ✅) |
| Cockpit **Sem prazo 3** JS | aba Ordens de serviço | JS click → `/operation/service-orders` · **1–3 de 3** · **OS-1/2/3** · chip **Em aberto** ✅ |
| Cockpit **Abrir lista Receber vencidos** JS | aba Geral Prioridades | JS click no card → `/financial/titles/receivable` · **1–6 de 6** · chip **Vencidos R$ 463** ✅ (mesmo padrão JS de **Ver listagem →**) |
| Retenções relatório | `/fiscal/reports/withholdings` | *Relatório de retenções* · IN 1234/PCR/ISS · **Total retido: R$ 0,00** · empty *Nenhuma retenção no período* |
| Atividades de serviço | `/fiscal/service-activities` | **1–2 de 2** (Manutenção e reparo / Montagem e instalação); **Nova atividade** → overlay **8 campos** fiscais visíveis |
| Show **PC-1** | `/operation/purchases` tabela | Overlay **PC-1** · **TechRent Equipamentos** · R$ **100** · *Financeiro pendente* · abas **Resumo**, **Itens (1)**, **NF-e** · **Imprimir compra**, **Ver NF-e fiscal**, transição **Confirmada** |
| Devoluções bulk reteste | `/operation/returns` | **1–1 de 1** (DEV-1); barra bulk **não aparece** — seed insuficiente para teste 2+ linhas |

**Quirks automação R50:** clique na linha da compra abre show (sem botão Visualizar na tabela); **Ver origem** em movimentação pode abrir overlay de outra aba se workspace tiver show pendente — fechar antes de validar destino.

**Estado demo pós-R50:** inalterado vs R49 (modals fechados sem submit).

### Rodada 51 — evidências browser

| Fluxo | Registro | Resultado |
|-------|----------|-----------|
| Cockpit **Vencendo (7 dias) 1** JS | aba Locações | JS click → `/commercial/rentals` · `tql=status = "active"` · **1–10 de 25** (chip **Ativo 3**) — KPI **1 ≠ listagem filtrada** ⚠️ (`CockpitDrilldownService::rentalsExpiringDrilldown` — `listParams` sem `end_date` 7d) |
| Cockpit **Parcialmente enviadas 5** JS | aba Locações | JS click → `/commercial/rentals` · **1–5 de 5** · situação **Parcialmente enviada** (LOC-DEMO-PARTIALLY_SHIPPED-01…05) ✅ |
| Cockpit **Parcialmente retornadas 5** JS | aba Locações | JS click → `/commercial/rentals` · **1–5 de 5** · **LOC-DEMO-PARTIALLY_RETURNED-01…05** ✅ |
| Cockpit **Abrir lista Pagar — hoje** JS | aba Geral Prioridades | JS click → `/financial/titles/payable` · **1–3 de 3** · chip **Vencem hoje R$ 750** ✅ |
| Cockpit **Abrir lista Receber — hoje** JS | aba Geral Prioridades | JS click → `/financial/titles/receivable` · **1–2 de 2** · chip **Vencem hoje R$ 112** ✅ |
| Cockpit aba **Atendimentos** | `/cockpit` | Widgets **Chamados abertos 6**, **SLA em risco 0**, **Aguardando encerramento 0**; gráficos conformidade/volume (lazy load ~2s) — *correção R49: não é "Pedidos em aberto 5"* |
| Cockpit **SLA em risco 0** JS | aba Atendimentos | JS click → `/operation/tickets` · **1–6 de 6** · chip **Em risco : 0** (não pressionado) — KPI **0 abre listagem inteira** ⚠️ |
| Show **CH-6** reteste hero | `/operation/tickets` | Overlay **CH-6** · **Betoneira parou na obra** · **Silva Locações** · *Aberto* · hero **Iniciar atendimento** / Aguardando cliente / Cancelar / Gerar O.S. · abas **Timeline**, **Nova ocorrência**, **Resumo** · SLA **No prazo** (1ª resposta 09/09, resolução 23/09) · 5 chamados relacionados |
| Unidades reteste | `/settings/product-units` | **1–17 de 17**; inline **Editar/Excluir**; **Nova unidade** (CRUD overlay — R39: Código* + Nome*) ✅ · `/settings/units` continua **404** |

**Quirks automação R51:** show chamado abre overlay após clique em **CH-6** ou **Ver chamado** (~1s); modal show intercepta cliques na listagem — fechar antes de nova ação; widgets KPI **0** ainda são clicáveis e navegam (sem empty state no cockpit).

**Estado demo pós-R51:** inalterado vs R50 (modals fechados sem submit/cancelamento).

### Rodada 52 — evidências browser

| Fluxo | Registro | Resultado |
|-------|----------|-----------|
| Cockpit **Orçamentos abertos 25** JS | aba Comercial | JS click → `/commercial/quotations` · chips **Em aberto 24** + **Pendente 1** = **25** ✅ |
| Cockpit **Vendas hoje R$ 362/2** JS | aba Vendas | JS click → `/operation/sales` · **1–2 de 2** · chip **Aprovada R$ 362 (2)** ✅ |
| Cockpit **Vendas no mês R$ 593/8** JS | aba Vendas | JS click → `/operation/sales` · **1–8 de 8** · chip **Aprovada R$ 593 (8)** ✅ |
| Cockpit **Devoluções em aberto 1** JS | aba Vendas | JS click → `/operation/returns` Kanban · chip **Aprovada 1 · R$ 350** · card **DEV-1** ✅ |
| Cockpit **Aguardando encerramento 0** JS | aba Atendimentos | JS click → `/operation/tickets` · **1–6 de 6** · chip **Aguardando : 0** (não pressionado) — KPI **0 abre listagem inteira** ⚠️ |
| Cockpit **Receber — 7 dias 0** JS | aba Geral | JS click → `/financial/titles/receivable` · **1–1 de 1** · chip **Vencem hoje R$ 112 (2)** — KPI **0 ≠ listagem** (filtro errado ou `listParams` ausente) ⚠️ |
| Cockpit **Pagar — 7 dias 0** JS | aba Geral | JS click → `/financial/titles/payable` · **0–0 de 0** empty ✅ |
| Chamados Kanban reteste | `?view=kanban` | Coluna **Aberto 6** · cards CH-1…CH-6 · badge **Em risco** em todos — chips tabela/cockpit **Em risco : 0** (SLA coluna *Pausado* — possível nomenclatura ≠ KPI; ver R46) ⚠️ |
| Kanban card **CH-6** clique | 1º clique | Show **não abriu** (quirk R49 — usar **Ver chamado** ou delay ~1s) |
| Políticas de SLA | `/settings/sla-policies` | **1–2 de 2**; **Editar** → modal **8 spinbuttons + 3 switches** (~12 campos: prazos 1ª resposta/resolução por prioridade + toggles) ✅ |
| Campos extras create | `/settings/custom-fields` | Empty *Nenhum campo extra*; **Novo campo** → modal **8 campos** (Módulo/Escopo/Tipo/Chave/Rótulo/Grupo/Ordem + toggle Ativo) ✅ |
| NCM create overlay | `/fiscal/ncms` | **0–0 de 0** empty; **Novo NCM** → overlay **Novo NCM** · **7 campos** visíveis (Código NCM*, Início/Fim vigência, Descrição*, Tipo/Número/Ano ato) ✅ |
| Webhooks reteste | `/platform/webhooks` | **1–1 de 1** · URL `https://example.com/webhooks/gestaohub` · **Novo webhook** ✅ |
| Construtor reteste | `/construtor` | **1–2 de 2** telas · **Nova tela** · link **Conexões** → `/construtor/connections` ✅ · `/platform/construtor` → **404** (rota correta: **`/construtor`**) |

**Quirks automação R52:** navegações cockpit sequenciais (paralelas sobrescrevem URL); drill-down KPI **0** ainda navega e abre listagem completa; **Receber 7d** com KPI zero pode abrir CR com chip *Vencem hoje* ativo.

**Estado demo pós-R52:** inalterado vs R51 (modals/overlays fechados com Escape — NCM, SLA, custom-fields — sem Salvar).

### Rodada 53 — evidências browser

| Fluxo | Registro | Resultado |
|-------|----------|-----------|
| Cockpit **Receber — a vencer R$ 1.050/1** JS | aba Financeiro | JS click → `/financial/titles/receivable` · **1–1 de 1** · chip **A vencer R$ 1.050 (1)** ✅ |
| Cockpit **Recebidos R$ 516/4** JS | aba Financeiro | JS click → `/financial/titles/receivable` · **1–4 de 4** · chip **Recebidos R$ 516 (4)** ✅ |
| Cockpit **Pagos R$ 350/1** JS | aba Financeiro | JS click → `/financial/titles/payable` · **1–1 de 1** · chip **Pagos R$ 350 (1)** ✅ |
| Cockpit **Pagar — a vencer 0** JS | aba Financeiro | JS click → `/financial/titles/payable` · **0–0 de 0** empty ✅ |
| Cockpit **Propostas 0** JS | aba Comercial | JS click → `/commercial/rentals` · **1–10 de 25** — KPI **0 abre listagem inteira** (sem filtro proposta) ⚠️ |
| Cockpit **Cotações abertas 0** JS | aba Compras | JS click → `/operation/purchase-quotes` · **0–0 de 0** empty ✅ |
| Cockpit **Pendentes aprovação 0** JS | aba Vendas | JS click → `/operation/sales` · **0–0 de 0** empty ✅ |
| Cockpit **Vencendo no mês 0** JS | aba Fiscal | JS click → `/fiscal/billing` · calendário **Set/2026** (destino billing, não empty) ✅ |
| CP **Novo título** overlay | `/financial/titles/payable?_modal=create` | Overlay **4 campos** visíveis (Parceiro, Descrição, Valor*, Vencimento*) + **Modo avançado** colapsado — W5 ✅; submit **Salvar** não testado (débito R42) |
| Naturezas operação | `/fiscal/operation-natures` | **1–5 de 5**; **Nova natureza** → overlay **7 campos** (Nome*, Grupo tributário, Padrão, Direção, CFOP interno/interestadual, Ativo) ✅ |
| Campos obrigatórios | `/settings/form-required-fields` | Abas módulo (Parceiros, Produtos, Bens, Financeiro, Comercial, Envios, Retornos, Vistorias, Chamados) + switches; botão **Salvar** ✅ |
| Campos obrigatórios 404 | `/settings/required-fields` | **404** — rota correta: **`/settings/form-required-fields`** |
| Conexões | `/construtor/connections` | Empty **0–0 de 0** · **Nova conexão** · copy sobre APIs criptografadas ✅ |
| Cockpit **Negociações pendentes 0** JS | aba Comercial | JS click → `/commercial/rentals` · **1–10 de 25** · chip **Em aberto R$ 0,00 (0)** — KPI **0 abre listagem inteira** (mesmo padrão Propostas) ⚠️ |
| Cockpit **Com reserva 0** JS | aba Estoque | JS click → `/stock` · **1–16 de 16** — KPI **0 abre listagem inteira** (mesmo padrão Saldo zerado) ⚠️ |
| Alíquotas ICMS create | `/fiscal/interstate-rates` | **1–15 de 15**; **Nova alíquota** → modal **4 campos** (UF origem*, UF destino*, Alíquota %*, toggle Ativo) ✅ |

**Quirks automação R53:** navegações cockpit sequenciais (paralelas sobrescrevem URL); KPI **0** com empty state correto em Cotações abertas, Pendentes aprovação, Pagar a vencer; KPI **0** sem filtro em Propostas, Negociações pendentes e Com reserva; `/settings/required-fields` → **404**.

**Estado demo pós-R53:** inalterado vs R52 (modals/overlays fechados com Escape — naturezas, campos obrigatórios, CP create — sem Salvar).

### Rodada 54 — evidências browser

| Fluxo | Registro | Resultado |
|-------|----------|-----------|
| Construtor de telas **Nova tela** | `/construtor` → Nova tela | Hero **Rascunho** · CTAs **Desfazer/Refazer/Salvar/Publicar** · chat **4 sugestões** (Dashboard contratos, Equipamentos disponíveis, Contratos vencendo, Faturamento por cliente) · preview *Sua tela aparecerá aqui* ✅ |
| Classificações create | `/settings/partner-classifications` | **1–11 de 11** · **Nova classificação** → modal **1 campo** (*Nome*) ✅ |
| Canais de venda create | `/settings/sales-channels` | **1–9 de 9** · **Novo canal de venda** → modal **1 campo** (*Nome*) ✅ |
| Reservas chip + show | `/operation/commitments` | Chip **Dependentes de retorno 1** → **1–1 de 1** · **LOC-OP012** · **Detalhe** → overlay *Reserva · Andaime reserva demo (OP012-DEMO)* · período **07/09–10/09/2026** · tipo **Reserva** ✅ |
| Grupos tributários create | `/fiscal/tax-groups` | **1–3 de 3** · **Novo grupo** → modal **fullscreen** · abas **Dados/ICMS/IPI/PIS/COFINS/IBS/CBS/Estados** · aba Dados: **Nome*, Padrão, Ativo, Descrição** ✅ |
| Simulador fiscal **Simular** | `/fiscal/simulator` | Tour **Fechar** (CDP) · defaults **R$ 1.000** + grupo *Locação de equipamentos móveis* · painéis **Legado** ICMS **0%** R$ 0 / IPI 0% / PIS 1,65% R$ 16,50 / COFINS 7,6% R$ 76,00 · total legado **R$ 92,50** · **Reforma** CBS 0,9% R$ 8,17 + IBS Est. 0,1% R$ 0,91 · total reforma **R$ 9,08** · **Retenções** cTribNac 99.04.01 · líquido **R$ 1.000,00** ✅ |
| Assistente IA | `/ai/chat` | Hub **Ações disponíveis** (18 itens parceiros/etiquetas) · **5 conversas recentes** · **Abrir assistente** → overlay chat · **3 sugestões** (Buscar parceiro, Cadastrar CNPJ, Filtrar inativos) · input + **Falar/Enviar** ✅ |
| Cockpit **Sem prazo 3** JS | aba Ordens de serviço | JS click → `/operation/service-orders` · **1–3 de 3** · chip **Em aberto** ✅ (reteste R50) |
| Cockpit aba **O.S.** widgets | `/cockpit?tab=service-orders` | **Vencidas/Hoje/Amanhã/Futuras 0** · **Sem prazo 3** · prioridades Baixa→Muito urgente **0** (lazy load ~2s) ✅ |
| Cockpit **Vencidas 0** JS | aba Ordens de serviço | JS click → permanece **`/cockpit`** — KPI **0 clicável sem abrir listagem/empty** (≠ Pagar vencidos 0 → empty R53) ⚠️ |
| Tipos de endereço create | `/settings/address-types?_modal=create` | **1–5 de 5** · overlay **Novo tipo de endereço** · **1 campo** (*Nome*) + toggle **Tipo principal** · **Adicionar/Cancelar** ✅ |
| Configurações PDV reteste | `/settings/pdv-settings` | Abas **Financeiro/Balcão/Impressão** · **Lançamentos automáticos** (8 planos de contas mapeados) · centro de custo · toggle *Lançar abertura de caixa no financeiro* · **Salvar configurações** ✅ |
| Config PDV 404 | `/settings/pdv` | **404** — rota correta: **`/settings/pdv-settings`** |

**Quirks automação R54:** tour simulador bloqueia clique **Simular** — fechar via CDP/JS; navegações paralelas de abas Inertia sobrescrevem URL (simulator ↔ tax-groups); cockpit O.S. KPI **0** (Vencidas/Hoje) clicável mas não navega para listagem; reservas chip filtra após ~2s reload; Construtor de telas rascunho **Nova tela** na URL — não publicar.

**Estado demo pós-R54:** inalterado vs R53 (modals/overlays fechados com Escape — simulador, assistente IA, tipos endereço, grupos tributários — sem Salvar/Publicar).

### Rodada 55 — evidências browser

| Fluxo | Registro | Resultado |
|-------|----------|-----------|
| Etiquetas listagem + **Designer** | `/settings/product-labels` | **1–3 de 3** · **Designer** → overlay *A4 genérico* (mesma URL, não `/studio`) · elementos **Texto/Código de barras/QR/Imagem/Linha/Retângulo** · **Pré-visualizar/Salvar layout/PDF** · CTA **Assistente de etiquetas** ✅ |
| Importação / exportação reteste | `/platform/import-export` | Combobox **Parceiros/Produtos/Títulos** · dropzone CSV · **Baixar modelo** · **Importar planilha** disabled sem arquivo · links **Exportar parceiros/produtos/títulos** ✅ |
| PDV balcão hub | `/platform/pdv` | **2 caixas · 0 abertos** · **CX01 Matriz** e **CX02 Campinas** *Fechados* · CTAs **Histórico de turnos/Parametrização/Cadastro de caixas** ✅ |
| PDV **Abrir caixa** CX01 | clique card CX01 | Modal **Abrir caixa** · *Caixa 01 — Matriz* · **Saldo inicial** 0 · toggle **Lançar abertura no financeiro** · **Cancelar/Abrir caixa e vender** — cancelado (terminal não aberto) ✅ |
| Cockpit **Hoje 0** JS | aba Ordens de serviço | JS click → `/operation/service-orders` · empty **Nenhuma O.S.** · **0–0 de 0** ✅ *(R55: **Vencidas 0** parecia ficar em `/cockpit` — corrigido R56: falso negativo de automação)* |
| Caixas PDV listagem + create | `/settings/pdv-registers` | **1–2 de 2** · **Novo caixa** → overlay **Nome*, Código, Filial*, Conta caixa*, Ativo** · Escape sem salvar ✅ |
| Balanças PDV empty + create | `/settings/pdv-scales` | **0–0 de 0** · empty *Nenhuma balança* · **Nova balança** → overlay **Nome*, Modelo, Protocolo, Ativa** · Escape sem salvar ✅ |

**Quirks automação R55:** designer etiquetas abre **overlay** na listagem (não navega); PDV abrir caixa modal demora ~2s após clique no card; cockpit KPI O.S. **0** navega com delay Inertia (~2–3s) — aguardar antes de julgar URL (ver R56).

**Estado demo pós-R55:** inalterado vs R54 (caixa não aberto, modals fechados com Escape — etiquetas designer, caixas/balanças create).

### Rodada 56 — evidências browser

| Fluxo | Registro | Resultado |
|-------|----------|-----------|
| Cockpit O.S. **Vencidas 0** reteste | `/cockpit?tab=service-orders` | JS click → após ~3s → `/operation/service-orders` · empty **Nenhuma O.S.** ✅ *(corrige R54/R55: snapshot prematuro)* |
| Cockpit O.S. KPI **0** matriz | aba Ordens de serviço | **Hoje/Amanhã/Futuras** (amostra R56) + padrão idêntico para **Baixa/Média/Alta/Urgente 0** → `/operation/service-orders` empty ✅ |
| PDV **Histórico de turnos** | `/platform/pdv` → overlay | Mesma URL · **1–2 de 2** · colunas **Situação/Saldo abertura/Abertura** · datas **07/09** e **06/09/2026** ✅ |
| PDV **Parametrização** | hub PDV | → `/settings/pdv-settings` · abas **Financeiro/Balcão/Impressão** ✅ |
| PDV **Cadastro de caixas** | hub PDV | → `/settings/pdv-registers` · título *Caixas PDV* (≠ overlay Histórico) ✅ |
| Empresas plataforma | `/platform/tenants` | **1–2 de 2** · *Junior Calsolari* + *Obra Fácil Locações* · CTA **Nova empresa** ✅ |
| Empresas rota errada | `/tenants` | **404** — correta **`/platform/tenants`** (menu Plataforma → Empresas) ✅ |
| **Nova empresa** create | overlay `/platform/tenants` | **18 campos:** Identificador*, Tipo pessoa*, CPF*, Nome*, Nome fantasia, Telefone*, E-mail empresa, CEP*, Logradouro*, Número*, Complemento, Bairro*, Cidade*, UF*, Código IBGE, Nome admin*, E-mail admin*, Senha* · Escape sem salvar ✅ |
| Webhooks listagem | `/platform/webhooks` | **1–1 de 1** · URL `https://example.com/webhooks/gestaohub` ✅ |
| **Novo webhook** create | overlay | **URL de destino*, Evento*, Segredo** · Escape sem salvar ✅ |

**Quirks automação R56:** PDV **Histórico de turnos** = overlay na mesma URL; **Parametrização/Cadastro de caixas** = navegação Inertia (~3s); cockpit aba O.S. lazy load ~3s antes dos KPIs; KPI **0** exige JS click no `<button>` pai + espera ~3s; `/tenants` sem prefixo `platform/` → 404.

**Estado demo pós-R56:** inalterado (caixa não aberto, modals fechados com Escape — Nova empresa, Novo webhook).

### Rodada 57 — evidências browser

| Fluxo | Registro | Resultado |
|-------|----------|-----------|
| PDV **Abrir caixa** CX01 | `/platform/pdv` | Modal saldo 0 → **Abrir caixa e vender** → terminal inline · hub **2 caixas · 1 aberto** · card CX01 **Aberto/Continuar vendendo** ✅ |
| PDV terminal **busca produto** | terminal CX01 | Campo *Digite o código ou o nome* · busca **betoneira** → autocomplete **BET-200 R$ 220** / **BET-400 R$ 350** ✅ |
| PDV **carrinho** | BET-400 | Selecionar **Betoneira 400L** → **Adicionar produto** → linha carrinho BET-400 · **Finalizar venda** habilitado · **Cancelar** limpa carrinho ✅ |
| PDV **Operações de caixa** F8 | terminal | Painel **Reforço/Sangria/Fechar caixa** · saldo esperado **R$ 0,00** · fechamento valor contado **0** → caixa fechado · hub **0 abertos** ✅ |

**Quirks automação R57:** terminal abre **inline** na mesma URL (não rota separada); autocomplete exige digitar ≥3 chars; **Fechar caixa** submit demora ~3s; pós-fechar demo restaurado (**0 abertos**).

**Estado demo pós-R57:** caixa CX01 fechado (turno vazio registrado no histórico — +1 turno vs R56).

### Rodada 58 — evidências browser

| Fluxo | Registro | Resultado |
|-------|----------|-----------|
| **Editar webhook** | `/platform/webhooks` | Overlay **Editar webhook** · URL prefilled `https://example.com/webhooks/gestaohub` · Evento **`commercial_document.created`** · Segredo (password) · **Ativo** · Escape sem salvar ✅ |
| Empresa **clique linha** | `/platform/tenants` · *Obra Fácil Locações* | Abre overlay **Editar empresa** (≠ show) · seções Identificação/Endereço · CNPJ/Razão social · CTA **Excluir empresa e banco** · Escape sem salvar ✅ |
| PDV settings **Financeiro** | `/settings/pdv-settings` | **8 planos de contas** (vendas, devoluções, abertura, reforço, sangria, sobra, falta, fechamento) · centro de custo **Operacional** · toggle **Lançar abertura no financeiro por padrão** ✅ |
| PDV settings **Balcão** | aba Balcão | Cliente padrão **AO CONSUMIDOR** · canal **Loja física** · balança *Não utilizar* · NFC-e **Desabilitado** · toggles vendedor/cliente ✅ |
| PDV settings **Impressão** | aba Impressão | Texto rodapé default **Obrigado pela preferência!** ✅ |
| Cockpit **Propostas 0** JS | aba Comercial | JS click → `/cockpit/drilldown/open_proposals` · shell **Geral** sem tabela/listagem (≠ R53 `/commercial/rentals`) ⚠️ |
| Cockpit **Negociações pendentes 0** JS | aba Comercial | JS click + ~6s → `/commercial/rentals` ✅ *(confirma R53: KPI 0 abre listagem inteira)* |
| Cockpit **Com reserva 0** JS | aba Estoque | JS click → `/cockpit/drilldown/stock_reserved` · shell **Geral** sem listagem ⚠️ |
| Cockpit **Saldo zerado 1** JS reteste | aba Estoque | JS click → `/stock` · **1–16 de 16** (sem filtro saldo zerado — gap R53 mantido) ✅ |

**Quirks automação R58:** KPI **0** alguns scopes usam **`/cockpit/drilldown/{scope}`** e ficam em shell vazio; KPI **>0** ou **Negociações 0** navegam para rota de módulo; empresa **clique na linha = edit** (não show); rentals pode demorar paint após navegação Inertia (~4s).

**Estado demo pós-R58:** inalterado vs R57 (modals fechados Escape; nenhum Salvar).

### Rodada 59 — evidências browser

| Fluxo | Registro | Resultado |
|-------|----------|-----------|
| **CP Novo título** URL | `/financial/titles/payable?_modal=create` | Overlay **Novo título financeiro** · **4 campos W5** (Parceiro, Descrição, Valor*, Vencimento*) · Modo avançado colapsado ✅ |
| Preenchimento create | modal | Descrição **Audit R59 CP** · Valor **99,00** · Vencimento **07/09/2026** ✅ |
| Picker **Parceiro** | combobox async | Buscas **TechRent**, **Silva**, **Equip** → **Nenhum resultado** (automação não seleciona) ⚠️ |
| **Salvar** create | clique | Botão processa mas modal **permanece aberto** · listagem **1–4 de 4** inalterada · título **não persiste** (parceiro obrigatório implícito) ❌ |
| **Duplicar** workaround | linha *Audit R34 dup CP* → Duplicar título | Overlay **Duplicar título** · campos prefilled · Parceiro oculto no UI mas herdado do original · Descrição → **Audit R59 dup CP** · Valor **99,00** ✅ |
| **Salvar** duplicar | clique | Modal fecha · listagem **1–5 de 5** · chip **Vencem hoje R$ 849,00 ( 4 )** (+R$ 99 vs R$ 750/3) · linha **Audit R59 dup CP** R$ 99,00 no topo ✅ |

**Quirks automação R59:** picker Parceiro em create **não responde** a `browser_type`/`browser_fill` (async search); **Duplicar** herda `partner_id` silenciosamente mesmo com combobox vazio no snapshot; Escape fecha overlay bloqueado.

**Estado demo pós-R59:** +1 título CP **Audit R59 dup CP** R$ 99 vencimento hoje; caixa CX01 ainda **fechado** (R57).

### Rodada 60 — evidências browser

| Fluxo | Registro | Resultado |
|-------|----------|-----------|
| **Abrir caixa** CX01 | `/platform/pdv` | Modal **Abrir caixa** · saldo inicial **R$ 0** · **Abrir caixa e vender** → terminal inline ✅ |
| Busca produto | terminal | Código **BET-400** → dropdown **Betoneira 400L R$ 350,00** ✅ |
| Carrinho | Adicionar produto | Linha **BET-400** · **Finalizar venda** habilitado ✅ |
| Modal **Pagamento** | Finalizar venda | Forma **Dinheiro** · valor **350,00** · **Confirmar pagamento** → linha *Dinheiro R$ 350,00* ✅ |
| **Finalizar venda** F6 | pagamento completo | Overlay **Venda finalizada com sucesso!** · **VEN-12 · R$ 350,00** · saldo caixa **Dinheiro R$ 350,00** · CTAs Recibo / Nova venda / Continuar ✅ |
| UX-016 reteste | finalize | **Sem 500 Ignition** · **Sem "Saldo insuficiente"** (estoque OK para BET-400) ✅ |

**Quirks automação R60:** busca produto precisa código exato (**BET-400**); *betoneira* sozinha não dispara dropdown; modal pós-venda oferece **Recibo** (80 mm).

**Estado demo pós-R60:** caixa CX01 **aberto** · turno com venda **VEN-12** R$ 350 · +1 título CP R59 da rodada anterior.

### Rodada 61 — evidências browser

| Fluxo | Registro | Resultado |
|-------|----------|-----------|
| Listagem devoluções | `/operation/returns` | **1–1 de 1** · linha **DEV-1** · ações Visualizar/Imprimir/Excluir ✅ |
| **Kanban** | toggle | Coluna **Aprovada 1 R$ 350,00** · card **DEV-1** · AO CONSUMIDOR · **Ver na tabela** sincroniza filtro (badge **Filtrar 1**) ✅ |
| Bulk **1 linha** | checkbox DEV-1 | Barra **Excluir selecionados** + **Limpar** (≠ matriz 2+ regs — demo insuficiente) ⚠️ |
| **Nova devolução** | `?_modal=create` | Picker tabular vendas **1–10 de 12** · busca **VEN-12** + Selecionar → form completo ✅ |
| Form devolução VEN-12 | overlay (Escape) | **Betoneira 400L** qty 1 · **Depósito Principal** · estorno **R$ 350** · CTA **Devolver** · **não submetido** ✅ |
| Import-export reteste | `/platform/import-export` | Combobox **Parceiros/Produtos/Títulos** · dropzone CSV · **Importar planilha** disabled · links export · **Baixar modelo** ✅ |
| Show **VEN-12** pós-PDV | `/operation/sales` | Overlay **Detalhe da venda** · **AO CONSUMIDOR** R$ 350 · chip **Financeiro lançado** · hero **Gerar devolução** ✅ |
| Listagem vendas | chip | **Aprovada R$ 1.341,00 ( 12 )** — inclui VEN-12 pós-R60 ✅ |

**Quirks automação R61:** rota errada `/operation/sale-returns` → **404** (correto **`/operation/returns`**); picker Nova devolução: `browser_fill` na busca não filtra — usar **Executar busca** ou JS click na linha; `_record=VEN-12` na URL não abre show — usar **Ver venda**.

**Estado demo pós-R61:** inalterado vs R60 (devolução VEN-12 form fechado Escape; nenhum Salvar).

### Rodada 62 — evidências browser

| Fluxo | Registro | Resultado |
|-------|----------|-----------|
| Cockpit **Pagar — hoje** | JS click *Abrir lista* | → `/financial/titles/payable` · chip **Vencem hoje R$ 849 (4)** · listagem **1–4 de 4** (Audit R59, R34, R27, Aluguel R25) ✅ KPI alinhado |
| Cockpit **Receber — vencidos** | JS click *Abrir lista* | → `/financial/titles/receivable` · chip **Vencidos** · **1–6 de 6** · R$ 463 ✅ |
| CR listagem (sem filtro) | `/financial/titles/receivable` | **1–14 de 14** · **VEN-12** e **VEN-11** quitados (pós-PDV) no topo ✅ |
| Bulk **VEN-12 + VEN-11** | 2 quitados comerciais | Barra só **Baixar selecionados** + Limpar — **sem Estornar** (confirma R29/R33) ⚠️ |
| Chip **Recebidos R$ 866 (5)** | filtro | **1–5 de 5** · inclui **VEN-12** pós-R60 ✅ |
| Show **VEN-12** CR | Visualizar | Overlay **Detalhe do título** · **Quitado** · link doc comercial · **sem Estornar** ✅ |
| URL calendário CR | `?calendar_month=2026-09&…` | **500 ViteManifestNotFoundException** (`manifest.json` ausente) — navegação direta com query params ⚠️ |

**Quirks automação R62:** cockpit *Ver listagem →* via `browser_click` pode não disparar Inertia — **JS click no `<button>` *Abrir lista*** + ~3s funciona; CR calendário: preferir botão **Ver calendário** na UI (URL com `calendar_month` quebrou manifest em dev).

**Estado demo pós-R62:** inalterado vs R61 (CR **VEN-12** quitado visível em Recebidos; CP **4 vencendo hoje** R$ 849).

### Rodada 63 — evidências browser

| Fluxo | Registro | Resultado |
|-------|----------|-----------|
| CR **Ver calendário** (botão UI) | toggle | **Calendário de vencimentos** set/2026 · dias **4, 5, 6, 7** com contagem · **Ver listagem** volta à tabela ✅ (≠ URL direta com `calendar_month` — R62 deu 500) |
| **Novo cliente** W1 reteste | `?_modal=create` | Overlay **Novo cliente** · abas Dados gerais/Endereços/Contatos · **~15 campos visíveis** (Parceiro 7 + Endereço principal 8) · **Modo avançado** colapsado ✅ |
| Baixas | `/financial/settlements` | Listagem **1–13 de 13** · **Nova baixa** disponível ✅ |
| Fluxo de caixa **Realizado** | aba | **1–20 de 22** · linha **Venda VEN-12 R$ 350,00 07/09/2026** pós-PDV R60 ✅ · também DEV-1, VEN-11, aberturas caixa |

**Quirks automação R63:** contagem campos parceiro inclui bloco **Endereço principal** inline (meta matriz ≤6 refere-se só a identidade/contato — endereço é seção separada visível); fluxo caixa Realizado: busca `350` via type pode zerar lista — usar listagem sem filtro.

**Estado demo pós-R63:** inalterado vs R62.

### Rodada 64 — evidências browser

| Fluxo | Registro | Resultado |
|-------|----------|-----------|
| **CEP 01310-100** create cliente | blur Tab | Máscara **01310-100** OK · **logradouro/UF/cidade não preenchidos** na automação ⚠️ · API autenticada `/api/lookup/cep/01310100` retorna **Av. Paulista, Bela Vista, SP** ✅ (quirk React/onChange — blur lê state, não DOM) |
| Aba **Endereços** | empty → Adicionar | **Nenhum endereço alternativo** + copy orientando Dados gerais · **Endereço 2** tipo **Cobrança** + switch **Tornar principal** + **Remover** ✅ |
| Aba **Contatos** | empty | **Nenhum contato cadastrado** · **Adicionar contato** ✅ |
| **Novo fornecedor** W1 | `/partners/suppliers` | Mesmo `PartnerForm` · Tipo só **PF/PJ** (sem Estrangeiro) · Modo avançado: **Fornecedor checked+disabled** ✅ · listagem **1–20 de 25** |
| **Editar Ana Souza** | overlay | **Editar cliente** · CEP **01310-100** + endereço seed preenchido (demo: rua/cidade inconsistentes com CEP real — dado seed) ✅ |
| Cockpit aba **Financeiro** | toggle | KPIs **Receber** vencidos 6 · hoje 2 · a vencer 1 · **Recebidos 5** · **Pagar** hoje 4 · vencidos 0 · **Pagos** ✅ alinhado CR/CP |
| Cockpit Financeiro **Pagar — hoje** | JS *Ver listagem →* | → `/financial/titles/payable` chip **Vencem hoje** ✅ |

**Quirks automação R64:** CEP lookup exige **onChange React** antes do blur — `browser_type` fast + Tab não basta; validar CEP manualmente ou simular `input` event; cockpit aba Financeiro usa *Ver listagem →* (≠ *Abrir lista* da aba Geral).

**Estado demo pós-R64:** inalterado (forms parceiro fechados sem Salvar).

### Rodada 65 — evidências browser

| Fluxo | Registro | Resultado |
|-------|----------|-----------|
| **Novo lead** W1 | `?_modal=create` | Overlay **Novo lead** · abas Dados gerais/Endereços/Contatos/**Observações**/**Campos extras** · **sem CNPJ** no 1º paint (só Razão social*) · Tipo PF/PJ · Modo avançado colapsado ✅ |
| Listagem leads | `/partners/leads` | **1–20 de 25** · ação linha **Tornar cliente** + Editar/Excluir · Documento **—** nos leads seed ✅ |
| **Tornar cliente** | Agro Máquinas SA | Confirm `useConfirm` **Tornar cliente?** · Voltar / Tornar cliente · **cancelado** (Voltar) ✅ |
| DataTable **Colunas** | picker | Busca *Pesquisar coluna...* · ~28 colunas (endereço/contato/conta) · checkbox vazio rotulado **"on"** (a11y) ⚠️ · toggle Telefone funciona |
| DataTable **Filtrar** | painel | Empty **Nenhum filtro aplicado** · **+ Adicionar filtro** · **Aplicar** ✅ |
| PDV pós-VEN-12 | `/platform/pdv` | CX01 **Aberto** · **Dinheiro R$ 350** · terminal **Continuar vendendo** ✅ · CX02 Fechado |
| PDV **F8 Operações** | overlay | **Reforço** / **Sangria** / **Fechar caixa** · saldo esperado R$ 350 · lista sessão **VEN-12 R$ 350** ✅ |
| Resumo sessão vs breakdown | F8 | **Vendas (Dinheiro)** e **Sangrias** mostram **—** enquanto saldo = R$ 350 e há VEN-12 ⚠️ inconsistência de breakdown |

**Quirks automação R65:** lead create sem documento é intencional (captura rápida); picker Colunas tem checkbox sem label (**on**); F8 abre default na última op (Sangria/Reforço/Fechar) com form inline.

**Estado demo pós-R65:** inalterado (Tornar cliente cancelado; sangria/fechamento não submetidos; caixa CX01 permanece aberto R$ 350).

### Rodada 66 — evidências browser

| Fluxo | Registro | Resultado |
|-------|----------|-----------|
| **Nova transportadora** | `/partners/carriers` | Listagem **1–20 de 20** · create overlay · **Telefone *** obrigatório · abas Observações/Campos extras · Modo avançado: **Transportadora checked+disabled** ✅ |
| Boletos | `/financial/boletos` | Empty **Nenhum boleto encontrado** · CTAs **Pendente baixa** / **Processar retorno** / **Gerar remessa** (disabled) · link Contas a receber ✅ |
| Conciliação URL errada | `/financial/bank-reconciliation` | **404** — rota correta **`/platform/bank-reconciliation`** (sidebar Financeiro → Conciliação OK) ⚠️ |
| Conciliação | `/platform/bank-reconciliation` | Dropzone OFX + **Importar OFX** · copy *Importe extrato OFX…* ✅ |
| PDV **Histórico de turnos** | overlay (Voltar aos caixas → Histórico) | **1–4 de 4** · 1 Aberto + 3 Fechados CX01 · totais R$ 100 abertura · Fechar OK ✅ |

**Quirks automação R66:** Histórico de turnos interceptado se terminal de venda estiver aberto — **Voltar aos caixas** antes; `/financial/bank-reconciliation` 404 (prefixo tenant `platform`); 404 sem sessão pode redirecionar para **Entrar** — reautenticar se necessário.

**Estado demo pós-R66:** inalterado (forms fechados sem Salvar; CX01 aberto R$ 350; 4 turnos no histórico).

### Rodada 67 — evidências browser

| Fluxo | Registro | Resultado |
|-------|----------|-----------|
| Funcionários listagem | `/partners/employees` | **1–20 de 20** · Export CSV · Editar/Excluir ✅ |
| **Novo funcionário** | `?_modal=create` | Overlay · **CPF *** + Nome* + E-mail + Telefone + WhatsApp + bloco **Endereço principal** (~13 campos) · abas Observações/Campos extras · Modo avançado colapsado ⚠️ (matriz W1 dizia **3** campos — regressão ou meta desatualizada) |
| Representantes | `/partners/representatives` | **1–20 de 20** · create: Tipo PF/PJ + CPF* + endereço · papel Representante locked no avançado ✅ |
| Avalistas | `/partners/guarantors` | **1–20 de 20** · Novo avalista ✅ |
| Proprietários | `/partners/owners` | **1–20 de 20** · create Tipo+CPF+endereço · seed *Proprietário Equip. 269…* ✅ |
| DRE URL errada | `/financial/dre` | **404** (página pública *não encontrada*) ⚠️ |
| DRE menu | `/financial/reports/dre` | Redirect → `/platform/report-hub` aba Financeiro + overlay **Relatório** DRE · KPIs **23 títulos · R$ 7.190** · pago **R$ 1.216** · presets Hoje/Semana/Mês ✅ (UX-013) |

**Quirks automação R67:** `Novo funcionário` via `browser_click` pode não abrir overlay — preferir `?_modal=create`; `/financial/dre` ≠ `/financial/reports/dre`.

**Estado demo pós-R67:** inalterado (forms parceiro fechados sem Salvar; CX01 aberto R$ 350).

### Rodada 68 — evidências browser

| Fluxo | Registro | Resultado |
|-------|----------|-----------|
| **Nova filial** W2 | `?_modal=create` | **CNPJ** + **Razão social*** · Modo avançado: fantasia/telefone/e-mail + switches Matriz/Ativa (endereço **não** no create — só no edit) ✅ |
| **Editar Matriz** → aba Endereço | overlay | Abas Dados/Endereço/Fiscal/Certificado/Locação/Atendimento/Tributos · `AddressFields` CEP/logradouro/nº/compl/bairro/cidade/UF/IBGE ✅ |
| Depósitos URL errada | `/warehouses` | **404** — correta **`/settings/warehouses`** ⚠️ |
| Depósitos + create | `/settings/warehouses` | **1–5 de 5** · Novo: Filial* + Código* + Nome* ✅ |
| **Nova empresa** | `/platform/tenants` | **1–2 de 2** · create ~18 campos (Identificação + Endereço* + Admin*) — AddressFields inline ✅ |
| **P0** Avalistas/Proprietários | mid-session | Controllers + rotas + `partnerRoles` **removidos** · `/partners/guarantors` e `/owners` → **404** · cockpit **500** (`GuarantorPartnerController` missing) até `optimize:clear` + `dump-autoload` ⚠️ |
| Abas workspace órfãs | Recentes | Títulos crus **`partners.guarantors.index`** / **`partners.owners.index`** (routeTabMeta sem rota) ⚠️ |
| Cockpit pós-clear | `/cockpit` | OK · Pagar hoje **R$ 1.199 (5)** (≠ R$ 849/4 pré-R67 — demo drift) ✅ |

**Quirks automação R68:** remoção de papéis sem limpar abas abertas deixa labels Ziggy crus; 404 de rota tenant-scoped pode cair em página pública *Entrar*.

**Estado demo pós-R68:** papéis avalista/proprietário **indisponíveis** no app; CX01 presumido aberto; forms fechados sem Salvar.

### Rodada 69 — evidências browser

| Fluxo | Registro | Resultado |
|-------|----------|-----------|
| Sidebar **Parceiros** | Cadastros | Só **6** papéis (Leads…Representantes) — sem Avalistas/Proprietários ✅ alinhado R68 |
| **Novo cliente** | `?_modal=create` | Tipo/CNPJ/Razão + E-mail/Telefone/**WhatsApp/Telefone 2** + **Endereço principal** (`AddressFields`) · Modo avançado: papéis só até Representante (sem Avalista/Proprietário) · listagem **1–20 de 40** ✅ |
| Abas órfãs | workspace | Ainda **`partners.guarantors.index`** / **`partners.owners.index`** (título cru) ⚠️ |
| Usuários | `/settings/users` | **1–2 de 2** · Novo: Nome*/E-mail*/Senha*/Perfil · options Perfil **admin, operator, operator** (duplicata) ⚠️ |
| Formas de pagamento | `/settings/payment-methods` | **1–6 de 6** · Nova forma: ~12+ campos (parcelas/taxas/PDV/boleto) — create denso ⚠️ |
| Contas financeiras | `/settings/financial-accounts` | **1–3 de 3** · Caixa Filiais **R$ 356** / CC **R$ 10.050** / Poupança **R$ 5.000** · Nova: Nome*/Tipo + dados banco + CNAB ✅ |
| Label menu | sidebar | Cadastros→Financeiro: **Contas bancárias** vs Configurações: **Contas financeiras** (mesma rota) ⚠️ copy inconsistente |

**Quirks automação R69:** fechar abas órfãs manualmente (Fechar aba); forma de pagamento create sem modo avançado — tudo no 1º paint.

**Estado demo pós-R69:** inalterado (forms fechados sem Salvar); saldo Caixa Filiais **R$ 356** (drift vs R$ 350 pós-VEN-12).

### Rodada 70 — evidências browser

| Fluxo | Registro | Resultado |
|-------|----------|-----------|
| Plano de contas | `/settings/chart-of-accounts` | **1–15 de 15** · UX-001 OK · Nova conta: Código*/Nome*/Tipo*/Grupo DRE/Conta pai ✅ |
| Centros de custo | `/settings/cost-centers` | **1–4 de 4** · Novo: Código* + Nome* · só Editar inline (sem bulk) ✅ |
| Config. gerais | `/settings/general` | 7 abas · Dados: Nome **Gestão Hub** + TZ **America/Sao_Paulo** + logo ✅ |
| Aba **Numerações** | sequences | 10 seq. globais · **VEN- 13** / **DEV- 3** / **LOC- 4** / **ORC- 26** / **CH- 7** / **OS- 4** alinhados ao demo pós-PDV ✅ |
| CEP create cliente | React setter + blur | Máscara **01310-100** OK · logradouro/cidade **não** preenchem — `handleCepBlur` lê `address.zip_code` do state (não do DOM); setter nativo sem `onChange` MaskedInput falha ⚠️ (confirma R64) |

**Quirks automação R70:** CEP exige evento `onChange` do `MaskedInput` (não só `value` no DOM); abas órfãs `partners.*.index` ainda abertas na sessão.

**Estado demo pós-R70:** inalterado (forms fechados sem Salvar).

### Rodada 71 — evidências browser

| Fluxo | Registro | Resultado |
|-------|----------|-----------|
| Config gerais aba **Movimentações** | tab | Conteúdo = **Locação** (*Permitir informar o bem na locação*) — rótulo da aba **≠** conteúdo ⚠️ |
| Aba **Fiscal** | tab | NF-e vendas + NFS-e O.S. = **Desabilitado** · Salvar configurações fiscais ✅ |
| Aba **SMTP** | tab | Só labels Host/Porta(587)/Usuário visíveis no a11y — UI parece incompleta (sem senha/salvar no snapshot) ⚠️ |
| Aba **Domínio próprio** | tab | Campo *Domínio personalizado* placeholder `erp.suaempresa.com.br` ✅ |
| Layouts de impressão | `/settings/print-layouts` | **1–14 de 14** · Padrão Boleto/Carnê/Contrato/Fiscal/Fatura/Locação/Orçamento/O.S.… · Novo layout ✅ |
| Tipos de endereço | `/settings/address-types` | **1–5 de 5** · Novo tipo · colunas Nome/Tipo principal/Ativo ✅ |

**Quirks automação R71:** print-layouts demora ~2–3s no 1º paint (snapshot vazio inicial); abas órfãs `partners.*.index` persistem.

**Estado demo pós-R71:** inalterado.

### Rodada 72 — evidências browser

| Fluxo | Registro | Resultado |
|-------|----------|-----------|
| Tipos de contato | `/settings/contact-types` | **1–5 de 5** · Novo: **Nome*** · Adicionar/Cancelar ✅ |
| Origens de parceiro | `/settings/partner-origins` | **1–10 de 10** · Nova origem ✅ |
| Classificações | `/settings/partner-classifications` | **1–11 de 11** · Nova classificação ✅ |
| Canais de venda | `/settings/sales-channels` | **1–9 de 9** · Novo canal: **Nome*** ✅ |
| Situações | `/settings/statuses` | **Todos 97** · chips por módulo (Parceiro…Documento fiscal) · **1–10 de 97** ✅ |
| Chip **Locação 15** | filtro | Após ~2s → **1–15 de 15** (Inertia delay) ✅ |

**Quirks automação R72:** chip Situações precisa ~2s para refletir filtro no pager; abas órfãs `partners.*.index` ainda abertas.

**Estado demo pós-R72:** inalterado.

### Rodada 73 — evidências browser

| Fluxo | Registro | Resultado |
|-------|----------|-----------|
| Campos extras | `/settings/custom-fields` | Empty **Nenhum campo extra** · **Novo campo** → **8 campos** (Módulo/Escopo/Tipo/Chave/Rótulo/Grupo/Ordem + Ativo); Escopo sem Avalista/Proprietário ✅ |
| Campos obrigatórios | `/settings/form-required-fields` | 9 módulos · Parceiros: 7 papéis (sem Avalista/Proprietário) · **36 switches** genérico · Comercial: Orçamento…Devolução ✅ |
| Fechar abas órfãs | workspace | `partners.guarantors.index` + `partners.owners.index` **fechadas** ✅ |
| Config Notificações | `/settings/general` aba | **Stub** — só *Alertas in-app…* · 0 controles → **UX-021** ⚠️ |
| Config SMTP | aba SMTP | Host / Porta **587** / Usuário · sem senha/TLS/Salvar → **UX-022** ⚠️ |
| Sino header | dropdown | **Nenhuma notificação** ✅ |
| Balanças PDV | `/settings/pdv-scales` | Empty **0–0 de 0** · create: Nome* / Modelo / Protocolo **stub** (readonly) / Ativa ✅ |
| Políticas SLA | `/settings/sla-policies` | **1–2 de 2** (Obra urgente, Padrão) · create: Nome* + 3 switches + 8 metas min ✅ |

**Quirks R73:** create campos extras via `?_modal=create` (click toolbar às vezes não abre overlay no a11y); Protocolo balança hardcoded `stub`.

**Estado demo pós-R73:** abas órfãs removidas; sem persistência de dados.

### Rodada 74 — evidências browser

| Fluxo | Registro | Resultado |
|-------|----------|-----------|
| Caixas PDV | `/settings/pdv-registers` | **1–2 de 2** · CX01 Matriz / CX02 Campinas · ambos **Caixa Filiais** Ativo ✅ |
| Novo caixa | create | Nome* / Código / Filial* (default Campinas) / Conta caixa* / Ativo · **Cadastrar caixa** ✅ |
| Config PDV Financeiro | `/settings/pdv-settings` | 8 planos (vendas…fechamento) + centro **Operacional** + toggle abertura + **Salvar** ✅ |
| Aba **Balcão** | tab | Cliente **AO CONSUMIDOR** · canal **Loja física** · balança *Não utilizar* · NFC-e **Desabilitado** · 2 switches vendedor/cliente ✅ |
| Aba **Impressão** | tab | Rodapé *Obrigado pela preferência!* + Salvar ✅ |
| Webhooks | `/platform/webhooks` | **1–1 de 1** · `example.com/…/gestaohub` · evento *Documento comercial criado* · Ativo Sim ✅ |
| Novo webhook | create | URL* / Evento* (default *Parceiro criado*) / Segredo · **sem switch Ativo** no create (só no edit) ⚠️ |
| Construtor | `/construtor` | **1–3 de 3** · 3× título genérico **Nova tela** · link Conexões ✅ |
| Conexões | `/construtor/connections` | Empty **0–0** · copy APIs criptografadas · **Nova conexão** ✅ |
| Import/export | `/platform/import-export` | Combobox Parceiros/Produtos/Títulos · dropzone · Importar disabled · 3 exports ✅ |
| Assistente IA | `/ai/chat` | **18 ações** · **6** conversas todas *Nova conversa* · Abrir → 3 sugestões + Falar/Enviar ✅ |

**Quirks R74:** títulos genéricos Construtor (*Nova tela*×3) e IA (*Nova conversa*×6); webhook create sem Ativo; create caixa default Filial Campinas.

**Estado demo pós-R74:** inalterado.

### Rodada 75 — evidências browser

| Fluxo | Registro | Resultado |
|-------|----------|-----------|
| Simulador | `/fiscal/simulator` | 7 presets · R$ **1.000** · SP · Locação móveis · **Simular** → Legado **R$ 92,50** (PIS 16,50+COFINS 76) · Reforma **R$ 9,08** · líquido **R$ 1.000** ✅ |
| Tour → Tributações | quirk | Fechar tour / Escape pode navegar para `/fiscal/tax-groups` (R54) ⚠️ |
| Tributações | `/fiscal/tax-groups` | **1–3 de 3** (Locação móveis / Simples / Padrão) ✅ |
| Retenções | `/fiscal/reports/withholdings` | *Relatório de retenções* · IN 1234/PCR/ISS · **Total retido R$ 0,00** ✅ |
| Disponibilidade | `/availability` | **1–20 de 31** · período 07–20/09 · presets 7/14/30 ✅ |
| UX-009 rent params | `?rent_start=&rent_end=` | **Nova locação neste período** + coluna **Locar** ×20 ✅ |
| Calendário | `/availability/calendar` | Dia **7/09**: painel **20 produtos** · chips 12/0/2/6 · célula aria **12/3/5** → **UX-023** ⚠️ |
| ICMS interestadual | `/fiscal/interstate-rates` | Aba título *Alíquotas ICMS* · **1–15 de 15** · **Sincronizar catálogo** + **Nova alíquota** ✅ |
| Baixas | `/financial/settlements` | **1–10 de 13** · **Nova baixa** ✅ |

**Quirks R75:** tour simulador → tax-groups; label sidebar *ICMS interestadual* ≠ aba *Alíquotas ICMS*; UX-023 célula≠chips.

**Estado demo pós-R75:** inalterado.

### Rodada 76 — evidências browser

| Fluxo | Registro | Resultado |
|-------|----------|-----------|
| Fluxo caixa Provisionado | `/financial/cash-flow` | **1–20 de 22** (+1 vs R36) · tabs Provisionado/Realizado · chips Entradas/Saídas/Consolidado · **Exportar CSV** ✅ |
| Fluxo caixa Realizado | `?view=realizado` | **1–10 de 13** (= baixas R75) ✅ |
| NCM | `/fiscal/ncms` | Empty **0–0** · *Nenhum NCM* · **Sincronizar NCMs** + **Novo NCM** ✅ |
| Novo NCM | create | **7 campos** (Código*/Início/Fim/Descrição*/Tipo/Número/Ano ato) ✅ |
| Naturezas | `/fiscal/operation-natures` | **1–5 de 5** (Compra, Locação, Serviços, Retorno, Venda) ✅ |
| Nova natureza | create | Nome* / Grupo / Padrão / Direção / CFOP int+inter / Ativo · CTA **"Novo tributação"** → **UX-024** ⚠️ |
| Boletos | `/financial/boletos` | Empty **0–0** · *Nenhum boleto* · link CR · Gerar remessa disabled · Processar retorno ✅ |
| Modelos contrato | `/fiscal/contract-templates` | **1–3 de 3** · Novo modelo ✅ |
| Relatórios financeiros | `/financial/reports` | Hub 3 cards: **DRE gerencial** / **Fluxo de caixa** / **Títulos financeiros** + Abrir ✅ |

**Quirks R76:** UX-024 copy *Novo tributação*; NCM demo vazio (só sync/manual).

**Estado demo pós-R76:** inalterado.

### Rodada 77 — evidências browser

| Fluxo | Registro | Resultado |
|-------|----------|-----------|
| DRE rota dedicada | `/financial/reports/dre` | Redirect → `/platform/report-hub` com DRE: Registros **3** · Receitas **2.366** · Despesas **1.850** · Resultado **516** — UX-013 reteste ✅ |
| Hub relatórios | `/platform/report-hub` | Abas módulo: Extrato / CP / CR / Centro custos / Comissão / DRE / Plano contas / Contas bancárias ✅ |
| Posição estoque | `/stock` | **1–16 de 16** · chips Guarulhos **1** + Principal **1.025** · Ajuste / Transferir ✅ |
| Movimentações | `/stock/movements` | **1–10 de 42** (+2 vs R50/40) · clique linha → painel **Movimentação — Betoneira 400L** (Entrada / DEV-2 / saldo 99) + **Ver origem** — UX-012 ✅ |
| Transferências | `/stock/transfers` | **1–1 de 1** · Transferir → modal **Transferência entre depósitos** (Produto* / Origem* Campinas / Destino* Guarulhos / Qtd* / Obs) · cancelado Escape ✅ |
| Reservas | `/operation/commitments` | **1–20 de 24** · chips Ativos **19** / Aguardando alocação **19** / Dependentes retorno **1** / Concluídos **5** ✅ |
| Reserva show | Detalhe LOC-2026-001 | Painel **Locação · Betoneira 400L** · Silva Locações · Reservado · 07/09–07/10 · *Sem S/N (aguardando alocação)* · Ativo ✅ |
| Carnê boletos | `/financial/boletos/carnes` | Layout print **CARNÊ DE PARCELAS** · R$ **0,00** / pagador vazio · **Imprimir** ✅ |

**Quirks R77:** movimentações 42 vs cockpit KPI histórico 40; carnê sem títulos; painel Detalhe reserva às vezes bloqueia clique a11y até Fechar aparecer na árvore.

**Estado demo pós-R77:** inalterado (transferência não registrada; modals fechados).

### Rodada 78 — evidências browser

| Fluxo | Registro | Resultado |
|-------|----------|-----------|
| Envios | `/operation/shipments` | **1–1 de 1** · chip **Enviado 1** · **LOC-ROM-DEMO-001** · Imprimir/Detalhe/Excluir ✅ |
| Novo envio | create | Overlay: **Locação*** + **Data prevista** + **Modo avançado** (Filial/Depósito/Transportadora/Obs) + itens — W4 ✅ |
| Retornos locação | `/operation/rental-returns` | **1–1 de 1** · **LOC-ROM-DEMO-001** · Recebido ✅ |
| Novo retorno | create | Picker **Nenhuma locação com itens em posse** · **0–0** (seed — gap demo mantido) ✅ |
| Retorno show | Detalhe | Overlay heading **Retorno** + Fechar ✅ |
| Vistorias | `/operation/inspections` | **1–1 de 1** · **BET-400-001** · Detalhe/Editar/Excluir ✅ |
| Vistoria show | Detalhe | Overlay **Vistoria · BET-400-001** ✅ |
| Devoluções venda | `/operation/returns` | **1–2 de 2** (**DEV-2** + **DEV-1**) — seed desbloqueou matriz 2+ ✅ |
| Bulk devoluções | select all | **2 selecionados** · barra **Excluir selecionados** + **Limpar** (não executou exclusão) ✅ |
| Extrato hub | `/platform/report-hub` Abrir Extrato | **Registros 29** · Entradas **2.109** · Saídas **3.149** · Saldo **-1.040** · Hoje/Semana/Mês · Exportar/Imprimir ✅ |

**Quirks R78:** create retorno ainda vazio (demo sem itens em posse); envio Detalhe via a11y às vezes precisa 2º clique (mesmo padrão R77).

**Estado demo pós-R78:** inalterado (bulk Limpar; exclusão não submetida).

### Rodada 79 — evidências browser

| Fluxo | Registro | Resultado |
|-------|----------|-----------|
| Hub Abrir CP (parcial) | `/platform/report-hub` Abrir Contas a pagar | Overlay **Relatório** · *Carregando dados...* **>10s** sem dados → **UX-025** ⚠️ |
| Hub `_record` inválido | `?_modal=report&_record=financial-payable` | Mesmo hang infinito *Carregando…* (sem toast/erro) → **UX-025** ⚠️ |
| Contas a pagar | `?_modal=report&_record=financeiro.contas_pagar` | **Contas a pagar** · Registros **6** · Valor **1.549** · Pago **350** · Hoje/Semana/Mês · Exportar/Imprimir ✅ |
| Contas a receber | `financeiro.contas_receber` | Registros **10** · Valor **1.043** · Pago **708** ✅ |
| Contas bancárias | `financeiro.contas_bancarias` | Registros **3** · Caixa Filiais **356** / Sem conta **110** / Conta Corrente **50** ✅ |
| Kanban chamados DnD | `/operation/tickets?view=kanban` | Coluna **Aberto 6** · cards CH-1…6 · `draggable=null` · **0** dnd-kit — gap DnD **confirmado** (só abas workspace têm drag) ✅ |

**Quirks R79:** UX-025; Abrir confiável só com full navigation / id correto (`financeiro.*`).

**Estado demo pós-R79:** inalterado.

### Rodada 80 — evidências browser

| Fluxo | Registro | Resultado |
|-------|----------|-----------|
| Centro de custos | `?_modal=report&_record=financeiro.centro_custos` | Registros **2** · Operacional E **1.066** / S **550** / Saldo **516** · Sem centro E **1.300** / S **1.300** / **0** · Exportar/Imprimir ✅ |
| Comissão vendedores | `financeiro.comissao_vendedores` | Registros **2** · Comissão **0,00** · LOC-2 Urban Gamma **75** · LOC-3 Civil Delta **890** · Vendedor **—** ✅ |
| Plano de contas | `financeiro.plano_contas` | Registros **3** · Sem plano saldo **−184** · 1.9.01 Abertura **0** · 3.1.04 Vendas **700** ✅ |
| Hub Abrir Centro (parcial) | botão **Abrir** no card | Overlay **Relatório** · *Carregando…* **>8s** sem dados → **UX-025** reconfirmado ⚠️ |
| Leftover financeiro | `/financial/reports` | 3 cards: DRE gerencial · Fluxo de caixa · Títulos; **Abrir** DRE → hub + DRE carregado (Receitas **2.366** / Despesas **1.850** / Resultado **516**) ✅ |
| Fluxo de caixa | `/financial/cash-flow` | **1–10 de 22** · abas Provisionado/Realizado/Entradas/Saídas/Consolidado · Exportar CSV ✅ |

**Quirks R80:** UX-025 é específico do **Abrir no hub** (partial reload); entrada via `/financial/reports` ou URL `financeiro.*` funciona. Comissão demo com vendedor vazio e comissão 0.

**Estado demo pós-R80:** inalterado. Hub financeiro (`financeiro.*`) triado ponta a ponta (R77–80).

### Rodada 81 — evidências browser

| Fluxo | Registro | Resultado |
|-------|----------|-----------|
| Hub aba Cadastros | `/platform/report-hub` → Cadastros | 7 cards (Clientes…Serviços) · KPIs **Parceiros 149** / **Produtos 51** · placeholder *Buscar em Cadastros…* ✅ |
| Clientes | `cadastros.clientes` | Registros **40** · busca por nome · Exportar/Imprimir ✅ |
| Auditoria | `logs.sistema` | Registros **200** · Data/Hora · Junior/Sistema · eventos created + *Status da locação alterado* · *Título cancelado por estorno…* ✅ |
| Vendas | `vendas.vendas` | Registros **12** · Valor **1.093** · Custo **0** · Lucro **1.093** ✅ |
| Estoque saldo | `estoque.saldo` | Registros **16** · BET-400 Matriz **99** / Guarulhos **1** · MP-001 saldo **0** ✅ |
| NF-e | `fiscal.nfe` | Registros **2** · Valor total **82,00** ✅ |
| Ctrl+K | header | Paleta telas (Cockpit, Leads, Clientes… — **sem** Avalista/Proprietário) · query *Urban* → 3 parceiros (Norte/Gamma/Campinas) ✅ |
| Notificações | sino header | Empty *Nenhuma notificação* ✅ |
| Gia Ctrl+I | header | Painel *Digite se preferir falar por texto…* + **Enviar** + **Fechar Gia**; **navega para `/cockpit`** ao abrir a partir do hub ⚠️ quirk |

**Quirks R81:** Ctrl+I Gia troca aba ativa para Cockpit (sai do hub); `undefinedUrban` no Ctrl+K foi artefato de automação `browser_type` — input nativo *Urban* OK.

**Estado demo pós-R81:** inalterado. Amostras hub fora do financeiro: Cadastros / Vendas / Estoque / Fiscal / Auditoria ✅.

### Rodada 82 — evidências browser

| Fluxo | Registro | Resultado |
|-------|----------|-----------|
| Locações clientes | `contratos.locacoes_clientes` | Registros **2** · Valor/Lucro **965** ✅ |
| Devoluções venda | `vendas.devolucoes` | Registros **2** · Valor **700** · label **Lucro 700** (semântico estranho p/ devolução) ⚠️ |
| Orçamentos | `vendas.orcamentos` | Registros **25** · Valor **8.663** ✅ |
| O.S. relatório | `os.ordens` | Registros **3** · Valor/Lucro **150** ✅ |
| Compras | `estoque.compras` | Registros **5** · Valor **500** · **Lucro 500** (label genérico em compra) ⚠️ |
| Curva ABC produtos | `vendas.abc_produtos` | Registros **8** · #1 Betoneira **A 74,23%** · classes A/B/C ✅ |
| NFS-e | `fiscal.nfse` | Registros **3** · Valor **2.200** ✅ |
| NFC-e | `fiscal.nfce` | Registros **1** · Valor **89,90** ✅ |
| Aba Contratos | hub | 6 cards · KPIs Locações **25** / Propostas **0** / Orçamentos **25** ✅ |
| Aba Vendas | hub | **12** cards · KPI Vendas **12** · *Total vendido* **R$ 1.341** ≠ relatório **1.093** → **UX-026** ⚠️ |
| Aba O.S. | hub | 5 cards · KPI Ordens **24** / ativas **19** ≠ `os.ordens` **3** → **UX-026** ⚠️ |
| Aba Fiscal | hub | 3 cards (NF-e/NFC-e/NFS-e) · Documentos fiscais **21** ✅ |

**Quirks R82:** KPIs de categoria usam escopo/período diferente do runner do relatório (default Hoje/Semana/Mês no modal). Labels Valor/Custo/**Lucro** reutilizados em Compras e Devoluções.

**Estado demo pós-R82:** inalterado. Categorias hub inventariadas (cards) + amostras principais abertas.

### Rodada 83 — evidências browser

| Fluxo | Registro | Resultado |
|-------|----------|-----------|
| Aba Estoque | hub | 6 cards · KPIs **Saldos 16** / **Bens seriados 64** (saldo bate `estoque.saldo` 16) ✅ |
| Inventário na data | `estoque.inventario` | Registros **16** ✅ |
| Cotações compra | `estoque.cotacoes` | Empty **0** · *Nenhum registro* (bate listagem cotação empty) ✅ |
| Produtos comprados | `estoque.produtos_comprados` | Registros **5** · Valor **500** ✅ |
| Serviços contratados | `estoque.servicos_contratados` | Empty **0** ✅ |
| Aniversariantes | `cadastros.aniversariantes` | Empty **0** (filtro *Mês atual*) · combobox mês 1–12 ✅ |
| Produtos | `cadastros.produtos` | Registros **31** · KPI Cadastros *Produtos* **51** = **31**+**20** serviços (label KPI = catálogo total) ℹ️ |
| Serviços | `cadastros.servicos` | Registros **20** ✅ |
| Clientes que mais compram | `vendas.clientes_mais_compram` | Registros **7** · Valor **943** ✅ |
| Assinaturas | `contratos.assinaturas` | Registros **2** · Valor/Lucro **965** (= locações) ✅ |
| Aba Auditoria | hub | 1 card · KPI *Eventos de log* **266** ≠ relatório **200** → **UX-026** ⚠️ |

**Quirks R83:** Estoque KPI coerente com relatório; Auditoria/O.S./Vendas mantêm descompasso KPI↔runner. Hub categorias **todas inventariadas** (Cadastros…Auditoria).

**Estado demo pós-R83:** inalterado.

### Rodada 84 — evidências browser

| Fluxo | Registro | Resultado |
|-------|----------|-----------|
| Assistente IA hub | `/ai/chat` | **18 ações** (parceiros/etiquetas/CNPJ…) · conversas *Buongiorno* + várias *Nova conversa* · **Abrir assistente** → overlay + 3 sugestões + Falar/Enviar ✅ |
| Construtor | `/construtor` | **1–3 de 3** · títulos genéricos *Nova tela* · Editar/Excluir · link **Conexões** ✅ |
| Webhooks | `/platform/webhooks` | **1–1 de 1** · `https://example.com/webhooks/gestaohub` · Novo/Editar/Excluir ✅ |
| Empresas | `/platform/tenants` | **1–2 de 2** · Junior Calsolari + Obra Fácil · **Nova empresa** ✅ |
| Import/Export | `/platform/import-export` | Tipos Parceiros/Produtos/Títulos · dropzone CSV · Baixar modelo · Exportar 3 links · Importar disabled sem arquivo ✅ |
| Atividades serviço | `/fiscal/service-activities` | **1–2 de 2** · Manutenção e reparo · Montagem e instalação · **Nova atividade** ✅ |
| Atividades URL errada | `/operation/service-activities` | **404** — correta **`/fiscal/service-activities`** (menu Cadastros → Serviços) ⚠️ |
| Bens seriados BET-400 | produto edit → aba | Modo **Seriado** · **1–8 de 8** (BET-400-001…008) · **Novo bem** · Editar/Excluir ✅ |

**Quirks R84:** Construtor com 3 telas todas nomeadas *Nova tela* (seed sem título); `/operation/service-activities` 404 (padrão de rota errada documentado).

**Estado demo pós-R84:** inalterado (modal produto fechável sem salvar).

### Rodada 85 — evidências browser

| Fluxo | Registro | Resultado |
|-------|----------|-----------|
| CP Novo título | `/financial/titles/payable?_modal=create` | Overlay W5: Parceiro, Descrição, Valor*, Vencimento* + **Modo avançado** ✅ |
| CP picker Parceiro | query *Urban* | **3 opções**; seleção **Urban Norte Ltda (10.000.212/0001-22)** ✅ — R59 *Nenhum resultado* parece artefato de automação antiga |
| CP Salvar (automação) | desc *Audit R85 CP create* · R$ 77,00 · venc. 07/09/2026 | UI preenche; **Salvar** não persiste (lista permanece **1–6 de 6**; iframe/tour interceptou clique em Modo avançado). **Gap:** submit via browser MCP ainda flaky — Duplicar linha continua workaround |
| Kanban chamados DnD | `/operation/tickets` Kanban | Coluna **Aberto 6** (CH-1…6); cards `draggable=false`; sem `data-rbd` / dnd-kit / sortable → **DnD não implementado** (reconfirmado) ⚠️ |
| Conexões | `/construtor/connections` | Empty *Nenhuma conexão cadastrada* · **0–0 de 0** · copy sobre chaves criptografadas ✅ |
| Nova conexão | `?_modal=create` | Overlay: Nome*, URL base*, Descrição, Autenticação (Bearer/header), timeout 15s, Token · Cancelar/Salvar ✅ |

**Quirks R85:** Picker CP **funciona** (não é mais gap de busca); persistência create via automação continua falhando. Kanban sem biblioteca DnD no DOM.

**Estado demo pós-R85:** inalterado (título CP não criado; conexão não salva).

### Rodada 86 — evidências browser

| Fluxo | Registro | Resultado |
|-------|----------|-----------|
| Devoluções list | `/operation/returns` | **1–2 de 2** DEV-2 + DEV-1 ✅ |
| Bulk 2 regs | selecionar todos | Barra **Excluir selecionados** + **Limpar** ✅ |
| Confirm exclusão lote | Excluir selecionados | Modal *"Excluir 2 **devoluçãos**?"* + Voltar / Excluir → **UX-027** ⚠️ (não confirmado — demo preservada) |
| CR Recebidos | chip / lista | **1–5 de 5** quitados (VEN-12/11/9/8/5) ✅ |
| CR bulk 2 quitados | VEN-12 + VEN-11 | Barra só **Baixar selecionados** + **Limpar** (sem Estornar) — origem comercial/PDV, não baixa manual lote ⚠️ |
| CR estorno 2 manuais | — | **Ainda bloqueado** no demo (Abertura em aberto; sem 2 títulos manuais na mesma baixa) |

**Quirks R86:** UX-027 plural; estorno lote 2 manuais continua sem seed; quitados comerciais não expõem Estornar em bulk (comportamento já visto R29/R33).

**Estado demo pós-R86:** inalterado (exclusão devoluções cancelada via Voltar / navegação).

### Rodada 87 — evidências browser

| Fluxo | Registro | Resultado |
|-------|----------|-----------|
| Duplicar Abertura | CR Mais ações → Duplicar | Overlay **Duplicar título** · Descrição/Valor/Vencimento OK · **Parceiro vazio** → **UX-028** ⚠️ |
| Salvar R87a | picker Urban Norte + desc *Audit R87a CR lote* | Persistiu · chip Vencem hoje **3** / R$ 212 ✅ |
| Duplicar+salvar R87b | *Audit R87b CR lote* R$100 | Persistiu ✅ |
| Baixa lote 2 manuais | R87a+R87b → Baixar | Modal *2 título(s) · R$ 200,00* · Conta Caixa Filiais · Dinheiro → **Confirmar recebimentos** ✅ |
| Pós-baixa | chips | Recebidos **7** / R$ **1.066** (era 5/866) ✅ |
| Estorno lote 2 | R87a+R87b quitados → Estornar | Confirm *"Estornar confirmações em lote?"* · toast **"Recebimentos estornados."** ✅ |
| Pós-estorno | chips | Recebidos **5**/866 · Vencem hoje **4**/312 · R87a/b em aberto ✅ |
| Baixas | `/financial/settlements` | **1–10 de 15** (histórico inclui baixa estornada) ✅ |

**Quirks R87:** UX-028 (Duplicar sem parceiro); gap **CR estorno 2 manuais mesma baixa** **desbloqueado** nesta rodada. Toast de estorno CR correto (*Recebimentos…*) — contraste com UX-019 em CP.

**Estado demo pós-R87:** +2 títulos manuais em aberto (*Audit R87a/b CR lote* R$100 cada); Recebidos voltou ao patamar pré-baixa.

### Rodada 88 — evidências browser

| Fluxo | Registro | Resultado |
|-------|----------|-----------|
| CP Novo título | `?_modal=create` | Overlay W5 OK; picker *Urban* → 3 opts após debounce ✅ |
| CP Salvar create | desc/valor preenchidos + opção clicada | Modal **não fecha**; título **não** aparece — `partner_id` não amarra no `useForm` via automação (query text *Urban* ≠ seleção) ⚠️ |
| CP Duplicar R59 | → *Audit R88 dup CP* | Persistiu · lista **1–7 de 7** · Vencem hoje **6** / R$ **1.298** ✅ |
| Fluxo caixa Provisionado | `/financial/cash-flow` | **26** itens · chips Entradas/Saídas provisionadas · linhas *Em aberto* (VEN-10…) ✅ |
| Fluxo caixa Realizado | toggle **Realizado** | Dados mudam (R87a/b, VEN-12…) · chips **continuam** *"Entradas/Saídas provisionadas"* → **UX-029** ⚠️ |
| Kanban vendas | `?view=kanban` | Coluna **Aprovada 12** R$ 1.341 · sem DnD no DOM (reconfirmado) ⚠️ |

**Quirks R88:** Create CP ainda depende de **Duplicar** na automação; UX-029 copy dos chips no Realizado; Realizado lista movimentos de títulos depois estornados (R87a/b) — histórico esperado?

**Estado demo pós-R88:** +1 CP *Audit R88 dup CP* R$99 em aberto (7 títulos).

### Rodada 89 — evidências browser

| Fluxo | Registro | Resultado |
|-------|----------|-----------|
| Faturamento calendário | `/fiscal/billing` | Chips todos **R$ 0 (0)** · heading Calendário Set ✅ |
| Ver listagem | botão | **1–3 de 3** ciclos (LOC-2026-001 R$1050, LOC-2 R$75, LOC-3 R$890) · chips ainda 0 → **UX-030** ⚠️ |
| Modal ciclo | Ciclo **1** | Overlay *Ciclo 1* · Datas e vínculos · CTA **Faturar** ✅ (não executado) |
| Processar faturamento | confirm | *"Processar faturamento recorrente…?"* · Voltar/Processar ✅ (cancelado) |
| Kanban faturamento | toggle | **Pendente 3** R$ **2.015** · LOC-2026-001/2/3 · UX-003 OK (não fica calendário) ✅ |
| Boletos | `/financial/boletos` | Empty *Nenhum boleto* · hint → CR Imprimir · Pendente baixa / Processar retorno / Gerar remessa disabled ✅ |
| Contratos Kanban | `?view=kanban` | **Ativo 3** R$2015 · **Finalizado 6** · **Cancelado 5** (matriz antiga Ativo 4/Finalizado 5 desatualizada) ✅ |
| SLA create | `?_modal=create` | Nome* + 3 switches + **8** spinbuttons metas · densos ~12 campos 1º paint ✅ |
| Drilldown full visit | `/cockpit/drilldown/receivable_overdue` | Prop OK (*Contas a receber — vencidos*, 6 rows) · **modal não abre** → **UX-031** ⚠️ |
| Drilldown scope inválido | `/proposals`, `/negotiations` | **404** *Página não encontrada* ✅ (esperado) |

**Quirks R89:** UX-030 (chips calendário mentem zero); UX-031 (full visit drilldown sem modal — depende de `useEffect`/partial Inertia do clique no cockpit).

**Estado demo pós-R89:** inalterado (Faturar/Processar não confirmados).

### Rodada 90 — evidências browser

| Fluxo | Registro | Resultado |
|-------|----------|-----------|
| Cockpit **Abrir lista** | Receber vencidos | `/financial/titles/receivable` · chip Vencidos **6**/R$463 ✅ |
| Disponibilidade rota errada | `/commercial/availability` | **404** público (*Entrar*) — rota correta **`/availability`** ⚠️ |
| Disponibilidade lista | `/availability` | **1–20 de 31** produtos ✅ |
| Calendário dia **7** | `?view=calendar` | Célula *12 livres, **3** indisp., **5** em risco* · chips Livres **12** / Indisp. **2** / Em risco **6** → **UX-023** reconfirmado ⚠️ |
| Clique dia 7 | overlay | *Segunda-feira, 7 de setembro…* · **20 produtos neste dia** · Fechar ✅ |
| Reservas rota errada | `/operation/reservations` | **404** — correto **`/operation/commitments`** ⚠️ |
| Reservas lista + show | commitments | Chips Ativos **19** / Aguardando **19** / Dependentes **1** / Concluídos **5** · **1–20 de 24** · Detalhe → *Locação · Betoneira 400L (BET-400)* LOC-2026-001 ✅ |
| Transferências | `/stock/transfers` | **1–1 de 1** · **Transferir** → overlay *Transferência entre depósitos* (Produto/origem/destino/Qtd/Obs) ✅ |
| Drilldown clique normal | KPI vencidos | Vai para listagem (design: tem `listRoute`) ✅ |
| Drilldown **Shift+click** | mesmo KPI | Modal *Contas a receber — vencidos* · Exibindo **6 de 6** · `role=dialog` ✅ |
| Drilldown full visit | `/cockpit/drilldown/receivable_overdue` | Prop OK · **modal não abre** (`setDrilldownOpen` ausente no mount) → **UX-031** ⚠️ |

**Quirks R90:** rotas inventadas (`/commercial/availability`, `/operation/reservations`) → 404 com *Entrar* (parece shell central); UX-023 e UX-031 reconfirmados; Shift+click = caminho documentado no código para modal quando há `listRoute`.

**Estado demo pós-R90:** inalterado (transferência/faturamento não confirmados).

### Rodada 91 — evidências browser

| Fluxo | Registro | Resultado |
|-------|----------|-----------|
| Config Notificações | `/settings/general` aba | Só copy *Alertas in-app e e-mail por evento.* · 0 switches → **UX-021** reconfirmado ⚠️ |
| Config SMTP | aba SMTP | Host / Porta **587** / Usuário · sem senha, criptografia, teste nem **Salvar** → **UX-022** ⚠️ |
| Config Domínio próprio | aba | Placeholder `erp.suaempresa.com.br` · *Domínio personalizado* · sem **Salvar** → **UX-032** ⚠️ |
| Naturezas create | `?_modal=create` | **1–5 de 5** · CTA *"Novo tributação"* → **UX-024** reconfirmado ⚠️ |
| Hub Abrir Auditoria | card *Auditoria do sistema* | Modal · filtros Hoje/Semana/Mês · **REGISTROS 20** · Exportar/Imprimir ✅ (KPI hub **266** ≠ 20 → **UX-026**) |
| Hub `_record` inválido | `?_modal=report&_record=invalid-xyz` | Modal *Relatório* · *Carregando dados...* hang → **UX-025** ⚠️ |
| Hub Abrir DRE | Financeiro → DRE | Modal carrega · Receitas **2.566** / Despesas **2.050** / Resultado **516** · **3** grupos ✅ |
| Fluxo Realizado | `/financial/cash-flow` | Chips ainda *"Entradas/Saídas provisionadas"* → **UX-029** reconfirmado ⚠️ |

**Quirks R91:** stubs de settings (021/022/032) na mesma tela; UX-025 refinado para **deep-link/`_record` inválido** (Abrir válido Auditoria+DRE OK nesta rodada — contraste com hang CP em R79/R80 pode ser id-específico); UX-026 Auditoria 266 vs 20.

**Estado demo pós-R91:** inalterado.

### Rodada 92 — evidências browser

| Fluxo | Registro | Resultado |
|-------|----------|-----------|
| CP lista | `/financial/titles/payable` | **1–7 de 7** · Vencidos **6**/R$1.298 · Vencem hoje **0** · Pagos **1**/R$350 ✅ |
| CP Novo título | `?_modal=create` | Overlay W5 · 4 campos + Modo avançado ✅ |
| Picker Parceiro | *Urban* + debounce ~1,5s | 3 opts (*Norte/Gamma/Campinas*); clique → *Urban Norte Ltda* ✅ (≠ falha “Nenhum resultado” sem wait) |
| CP Salvar create | *Audit R92 create CP* R$77,77 | Modal **não fecha**; título **não** em CP nem CR → DOM `<select>` Tipo = **`receivable`** no create de **payable** → **UX-033** ⚠️ |
| Root cause | `FinancialTitleController::createFormProps` | `$resolvedType` usado em requiredFields mas **`defaults.type` só se `$duplicateFrom`**; form JS `defaults.type ?? 'receivable'` |
| Envios create | `?_modal=create` | *Novo envio* · Locação* + Data + Itens + Modo avançado (filial/depósito) · lista **1–1** Enviado ✅ |
| Vistorias create | `?_modal=create` | *Nova vistoria* · Retorno + Bem + Data + Laudo · lista **1–1** BET-400-001 ✅ |
| Notificações header | dropdown | *Nenhuma notificação* ✅ |

**Quirks R92:** falhas históricas de “CP create via automação” explicadas por **UX-033** (tipo errado), não só picker; Duplicar continua workaround (copia `type` do original). Chips CP “Vencem hoje 0” vs R88 “6” — títulos audit migraram para **Vencidos** com a data.

**Estado demo pós-R92:** inalterado (create CP não persistiu).

### Rodada 93 — evidências browser

| Fluxo | Registro | Resultado |
|-------|----------|-----------|
| Retornos create | `/operation/rental-returns?_modal=create` | Overlay **tabular** (≠ combobox vazio UX-004) · *Nenhuma locação com itens em posse* · **0–0** (demo sem elegíveis) ✅ |
| Locações lista | `/commercial/rentals` | **1–20 de 25** · Ativo **3**/R$2.015 · Finalizado **6**/R$1.017 · Cancelado **5**/R$1.155 ✅ |
| Locação create URL | `?_modal=create` sozinha | Overlay **não** abriu (precisa CTA) ⚠️ menor |
| Locação **Nova locação** | CTA | Overlay *Nova locação* · Cliente* + Início + Fim + Produtos + Modo avançado · *Próximo código: LOC-4* ✅ (W0) |
| Locação show | **Ver** LOC-2 | Overlay *LOC-2* · Ativo · Urban Gamma · R$75 · hero **Enviar** / Gerar cobrança (1) / Cancelar · *Próxima ação: Enviar* · andamento CONTRATADO **1** · Painel solar 400W ✅ |
| Hub Financeiro | `/platform/report-hub` | KPI Títulos **26** / R$7.489 / pago R$1.216 ✅ |
| Hub **Abrir** Contas a pagar | card | Modal carrega · **REGISTROS 7** · VALOR **1.648** · PAGO **350** · Exportar/Imprimir ✅ → **UX-025** nuance (Abrir válido OK) |
| PDV balcão | `/platform/pdv` | **2 caixas · 1 aberto** · CX01 terminal · Dinheiro R$350 · busca *cadeira* sem match óbvio · Finalizar disabled (carrinho vazio) ✅ |

**Quirks R93:** `?_modal=create` em locações sem CTA não abre (Inertia/`openTab` — deep-link frágil); PDV busca por nome genérico pode não sugerir (não catalogado como UX — precisa código/SKU conhecido); UX-033 permanece blocker de CP Novo título.

**Estado demo pós-R93:** inalterado.

### Rodada 94 — evidências browser

| Fluxo | Registro | Resultado |
|-------|----------|-----------|
| Orçamentos Kanban | `/commercial/quotations?view=kanban` | **Em aberto 24** R$8.313 · **Pendente 1** R$350 (ORC-2026-001) · cards ORC-25… · Carregar mais (4) ✅ |
| Orçamento show | card **ORC-25** | Overlay · Civil Delta · R$890 · Em aberto · hero Editar/Converter/Imprimir/Cancelar · hint *"complete: Depósito da venda, Forma de pagamento"* → **UX-034** ⚠️ |
| Orçamento create | **Novo orçamento** | *Novo orçamento* · Cliente* + Itens + Modo avançado · *Próximo código: ORC-26* · Desconto/Frete · Salvar orçamento ✅ (W3) |
| Docs fiscais lista | `/fiscal/documents` | **1–20 de 21** · Rascunho **11**/R$5.150 · Emitida **3** · Autorizado **7** ✅ |
| Doc fiscal show | Visualizar 1ª linha | *NF de compra* Rascunho · TechRent · R$100 · **Ver pedido de compra PC-5** · abas Resumo/Dados/Itens ✅ (UX-014 OK) |
| Doc fiscal create | **Novo documento** | Só picker *Documento comercial** + Continuar (W7) ✅ |

**Quirks R94:** UX-034 — Converter exige depósito/pagamento que o create essencial não coleta (fricção pós-W3); Kanban orçamentos sem DnD (gap produto).

**Estado demo pós-R94:** inalterado.

### Rodada 95 — evidências browser

| Fluxo | Registro | Resultado |
|-------|----------|-----------|
| Vendas lista | `/operation/sales` | **1–12 de 12** · Aprovada **12**/R$1.341 ✅ (antes 11) |
| Venda show | **VEN-12** | Overlay · AO CONSUMIDOR R$350 · *Financeiro lançado* · hero Concluído/Cancelado/**Gerar devolução**/Emitir NF-e ✅ |
| Venda create | **Nova venda** | Data emissão + Cliente* + Itens + Modo avançado colapsado ✅ (W3) |
| Cotações compra | `/operation/purchase-quotes` | Empty *Nenhuma cotação* · **0–0** ✅ |
| Cotação create | **Nova cotação** | *Nova cotação* · *Próximo código: COT-1* · Fornecedor* + Produtos + Modo avançado · ~**3** campos 1º paint ✅ (W7) |
| Chamados | `/operation/tickets` | **1–6 de 6** · Abertos **6** · Em risco **0** ✅ |
| Chamado create | **Novo chamado** | Filial* Matriz + Cliente* + Assunto* + Descrição + Modo avançado · Resumo SLA ✅ |
| Compras lista | `/operation/purchases` | **1–5 de 5** · Em aberto **4**/R$400 · Em andamento **1**/R$100 ✅ |
| Compra show | **PC-2** | Overlay · TechRent R$100 · *Financeiro pendente* · abas Resumo/Itens/NF-e · Imprimir/Ver NF-e · Em andamento/Confirmada ✅ |
| Compra create | **Nova compra** | *Próximo código: PC-6* · Fornecedor* + Itens · **2× Modo avançado** → **UX-035** ⚠️ |

**Quirks R95:** UX-035 (Modo avançado duplicado em compra); chamado create ainda mostra Filial* mesmo com default Matriz (copy do avançado também cita Filial — menor).

**Estado demo pós-R95:** inalterado.

### Rodada 96 — evidências browser

| Fluxo | Registro | Resultado |
|-------|----------|-----------|
| O.S. lista/Kanban | `/operation/service-orders` | **1–3 de 3** · Em aberto **3**/R$150 · Kanban OS-1…3 Silva Locações ✅ |
| O.S. show | card **OS-1** | Overlay · R$50 · *Financeiro pendente* · hero Editar/Em andamento/…/Imprimir/Emitir NFS-e · Assistência técnica ✅ |
| O.S. create | **Nova O.S.** | Cliente* + Modo avançado (1) · **Dados da O.S.** expandido (Situação/datas/Prioridade/Centro/Equipamento…) · **~17** campos visíveis → **UX-036** ⚠️ (≠ meta W3 ≤6 / matriz **4**) |
| Produtos | `/products` | **1–10 de 31** · Export CSV ✅ |
| Produto create | **Novo produto** | Nome* + Grupo + SKU · Modo avançado · **~2–3** campos ✅ (W2) |
| CR lista | `/financial/titles/receivable` | **1–16 de 16** · Vencidos **10**/R$775 · Vencem hoje **0** · A vencer **1**/R$1.050 · Recebidos **5**/R$866 ✅ |
| CR create | **Novo título** | Overlay W5 · Tipo DOM = **`receivable`** ✅ (contraste UX-033 só em payable) |
| Estoque | `/stock` | **1–16 de 16** · Principal **1.025** · Guarulhos **1** · Ajuste/Transferir ✅ |
| Ajuste estoque | CTA **Ajuste** | Overlay Tipo* Entrada/Saída · Qtd* · Produto* · Depósito* · Motivo · *Saldo atual: 0* (sem produto) ✅ |

**Quirks R96:** UX-036 — regressão/incompleto W3 em O.S.; CR seed cresceu (13→16, Recebidos 4→5); Ajuste genérico sem produto pré-selecionado mostra saldo 0 (esperado).

**Estado demo pós-R96:** inalterado.

### Rodada 97 — evidências browser

| Fluxo | Registro | Resultado |
|-------|----------|-----------|
| Serviços | `/services` | **1–10 de 20** · Export CSV ✅ |
| Serviço create | **Novo serviço** | Nome* + Unidade (UN default) · Modo avançado · **~1** input essencial ✅ (referência positiva) |
| Filiais | `/branches` | **1–5 de 5** · Campinas/Guarulhos/Ribeirão/Sorocaba/Matriz ✅ |
| Filial create | **Nova filial** | CNPJ + Razão social* · Modo avançado · *Adicionar filial* ✅ (W2) |
| Devoluções | `/operation/returns` | **1–2 de 2** · DEV-2 + DEV-1 ✅ |
| Devolução show | **DEV-2** | Overlay · AO CONSUMIDOR · R$350 · origem **VEN-12** · Betoneira BET-400 · Estorno boleto · título *Em aberto* R$350 ✅ |
| Baixas | `/financial/settlements` | **1–10 de 15** · rodapé **R$ 2.866,00** ✅ (antes ~12/R$2.316) |
| Nova baixa | CTA | Overlay · Título* (pré **VEN-10**) · Conta · Forma* (pré *Cartão de débito*) · Valor* · Data* · Observações · Registrar baixa ✅ |

**Quirks R97:** seed baixas cresceu (15); Nova baixa veio com título/forma pré-preenchidos (contexto/sessão — não catalogado como bug sem reteste limpo); UX-027 pluralização não retestado nesta rodada.

**Estado demo pós-R97:** inalterado (baixa não registrada).

### Rodada 98 — evidências browser

| Fluxo | Registro | Resultado |
|-------|----------|-----------|
| Depósitos | `/settings/warehouses` | **1–5 de 5** ✅ |
| Depósito create | **Novo depósito** | Filial* Campinas + Código* + Nome* ✅ (W2 referência) |
| Tabelas preço | `/commercial/price-tables` | **1–5 de 5** ✅ |
| Tabela show/edit | **Tabela Padrão 2026** | Overlay *Editar tabela* · **50 produto(s)** · BET-400… · Importar CSV · busca SKU ✅ |
| Tabela create | **Nova tabela** | Nome* + Tipo* + Válida de/até + Modo avançado ✅ (~4 campos) |
| Transportadoras | `/partners/carriers` | **1–10 de 20** · Export CSV ✅ |
| Transportadora create | **Nova transportadora** | **~14** campos 1º paint (contato + endereço) → **UX-037** ⚠️ (≠ matriz **4**) |
| Movimentações | `/stock/movements` | **1–20/1–10 de 42** · ← Voltar aos saldos ✅ |
| Painel movimentação | clique linha | *Movimentação — Betoneira 400L* · Venda/Entrada · **Ver origem** ✅ (UX-012) |
| Transferências (sidebar) | `/stock/transfers` | **1–1** · BET-400 Principal→Guarulhos ✅ |

**Quirks R98:** UX-037 (carriers alinhados ao form denso de clientes, não ao W1 enxuto); seed movimentações 40→42.

**Estado demo pós-R98:** inalterado.

### Rodada 99 — evidências browser

| Fluxo | Registro | Resultado |
|-------|----------|-----------|
| Fornecedores | `/partners/suppliers` | **1–10 de 25** · Export CSV ✅ |
| Fornecedor create | **Novo fornecedor** | **~14** campos + Endereço principal → **UX-037** ⚠️ |
| Representantes | `/partners/representatives` | **1–10 de 20** ✅ |
| Representante create | **Novo representante** | **~13** campos + CEP/endereço → **UX-037** ⚠️ |
| Leads | `/partners/leads` | **1–10 de 25** · Tornar cliente inline ✅ |
| Lead create | **Novo lead** | **~12** campos + endereço → **UX-037** ⚠️ |
| Envios | `/operation/shipments` | **1–1** · Enviado **1** · LOC-ROM-DEMO-001 ✅ |
| Envio show | **Detalhe** | Overlay · Enviado · Depósito Principal · item AND-M2 · Imprimir ✅ |
| Plano de contas | `/settings/chart-of-accounts` | **1–10 de 15** · Nova conta · sem error boundary ✅ (UX-001) |

**Quirks R99:** UX-037 confirmado como padrão `PartnerForm` (não só carriers); meta W1 ≤6 quebrada em leads/suppliers/reps/carriers (+ clients).

**Estado demo pós-R99:** inalterado.

### Rodada 100 — evidências browser

| Fluxo | Registro | Resultado |
|-------|----------|-----------|
| Funcionários | `/partners/employees` | **1–10 de 20** · Export CSV ✅ |
| Funcionário create | **Novo funcionário** | CPF* + Nome* + contato + **Endereço** · **~12** campos → **UX-037** ⚠️ |
| Centros de custo | `/settings/cost-centers` | **1–4 de 4** · só Editar inline ✅ |
| Centro create | **Novo centro** | Código* + Nome* · **2** campos ✅ (referência) |
| Formas pagamento | `/settings/payment-methods` | **1–6 de 6** ✅ |
| Forma create | **Nova forma** | **~13** campos · **sem** Modo avançado → **UX-038** ⚠️ |
| Atividades serviço | `/fiscal/service-activities` | **1–2 de 2** ✅ |
| Atividade create | **Nova atividade** | **8** campos fiscais (LC116/ISS/IBGE/NBS…) — densos, reconfirmado ⚠️ |

**Quirks R100:** UX-037 cobre todos os papéis PartnerForm restantes; UX-038 = settings create sem colapso; atividades fiscais densas já conhecidas (matriz).

**Estado demo pós-R100:** inalterado.

### Rodada 101 — evidências browser

| Fluxo | Registro | Resultado |
|-------|----------|-----------|
| Clientes | `/partners/clients` | **1–20 de 40** · Export CSV ✅ |
| Cliente create | **Novo cliente** | Tipo/CNPJ/Razão + contato + **Endereço principal** · **~15** campos → **UX-037** ⚠️ |
| Usuários | `/settings/users` | **1–2 de 2** ✅ |
| Usuário create | **Novo usuário** | Nome*/E-mail*/Senha*/Perfil · **4** campos ✅ · options Perfil **admin, operator, operator** (duplicata) ⚠️ |
| Layouts impressão | `/settings/print-layouts` | **1–14 de 14** · Designer/Duplicar/Restaurar/Editar/Excluir ✅ |
| Layout create | **Novo layout** | Nome*/Tipo*/Papel*/Orientação + Ativo/Padrão · **~6** · CTA *Criar e abrir designer* ✅ |
| Vistorias | `/operation/inspections` | **1–1 de 1** · **BET-400-001** ✅ |
| Vistoria create | **Nova vistoria** | Retorno + Bem + Data + Laudo · **~4** ✅ |
| Vistoria show | **Detalhe** | Overlay *Vistoria · BET-400-001* ✅ |
| Contas financeiras | `/settings/financial-accounts` | **1–3 de 3** ✅ · sidebar Cadastros=*Contas bancárias* ≠ Config=*Contas financeiras* → **UX-039** ⚠️ |
| Conta create | **Nova conta** | Nome*/Tipo + banco (cód/ag/conta/dígitos) + CNAB · **~8** ✅ |
| Conciliação | `/platform/bank-reconciliation` | Dropzone OFX + **Importar OFX** ✅ |

**Quirks R101:** UX-037 reconfirmado em clients; Perfil users com `operator` duplicado (já R71); UX-039 nomenclatura contas.

**Estado demo pós-R101:** inalterado.

### Rodada 102 — evidências browser

| Fluxo | Registro | Resultado |
|-------|----------|-----------|
| CP listagem | `/financial/titles/payable` | **1–7 de 7** · chips Vencidos **6** + Pagos **1** ✅ |
| CP create | **Novo título** | Essencial 4 campos OK; avançado **Tipo = Conta a receber** → **UX-033** ⚠️ |
| Settings Notificações | aba | Só copy *Alertas in-app…* · 0 inputs → **UX-021** ⚠️ |
| Settings SMTP | aba | Host/Porta/Usuário · sem Salvar → **UX-022** ⚠️ |
| Settings Domínio | aba | placeholder + copy · sem Salvar → **UX-032** ⚠️ |
| Canais de venda | `/settings/sales-channels` | **1–9 de 9** · create **Nome*** só → referência ✅ |
| Tipos endereço | `/settings/address-types` | **1–5 de 5** · create Nome* + switch Tipo principal ✅ |
| Fluxo caixa | Provisionado→Realizado | **26→15** regs; chips ainda *Entradas/Saídas provisionadas* → **UX-029** ⚠️ |
| Faturamento | Calendário → Kanban | chips calendário todos **0**; Kanban **Pendente 3** R$**2.015** → **UX-030** ⚠️ |
| Orçamentos Kanban | `/commercial/quotations` | Em aberto **24** + Pendente **1**; cards sem DnD (gap produto) |

**Quirks R102:** gaps P1/P2 reconfirmados sem regressão; auxiliares CRUD continuam enxutos (contraste com PartnerForm UX-037).

**Estado demo pós-R102:** inalterado.

### Rodada 103 — evidências browser

| Fluxo | Registro | Resultado |
|-------|----------|-----------|
| Tipos de contato | `/settings/contact-types` | **1–5 de 5** · create **Nome*** ✅ |
| Origens parceiro | `/settings/partner-origins` | **1–10 de 10** · create **Nome*** ✅ |
| Classificações | `/settings/partner-classifications` | **1–11 de 11** · create **Nome*** ✅ |
| Situações | `/settings/statuses` | **Todos 97** · chips por módulo · **1–20 de 97** ✅ |
| Situação create | **Nova situação** | Módulo/Cor/Chave/Rótulo/Ordem + 5 switches · **~10** · sem avançado → **UX-040** ⚠️ |
| Caixas PDV | `/settings/pdv-registers` | **1–2 de 2** ✅ |
| Caixa create | **Novo caixa** | Nome*/Código/Filial*/Conta caixa*/Ativo · **~5** ✅ |
| Naturezas | `/fiscal/operation-natures` | **1–5 de 5** ✅ |
| Natureza create | **Nova natureza** | Nome + Grupo + CFOPs… · `aria-label` **Novo tributação** → **UX-024** ⚠️ |
| O.S. | `/operation/service-orders` | **1–3 de 3** · Em aberto R$150 (3) ✅ |
| O.S. create | **Nova O.S.** | **~23** labels no 1º paint → **UX-036** ⚠️ (pior que R96 ~17) |

**Quirks R103:** auxiliares nome-único = referência W1; O.S. create regrediu em densidade aparente; UX-040 catalogado (P3 admin).

**Estado demo pós-R103:** inalterado.

### Rodada 104 — evidências browser

| Fluxo | Registro | Resultado |
|-------|----------|-----------|
| Campos extras | `/settings/custom-fields` | Empty *Nenhum campo extra* · **Novo campo** (`?_modal=create`) · **8** campos (Módulo/Escopo/Tipo/Chave/Rótulo/Grupo/Ordem + Ativo) · Escopo sem Avalista/Proprietário ✅ |
| Rota errada | `/settings/extra-fields` | **404** público — correta: **`/settings/custom-fields`** ⚠️ |
| Campos obrigatórios | `/settings/form-required-fields` | 9 módulos (Parceiros…Chamados) · 7 papéis · **Salvar** · ~36 switches genérico ✅ |
| Balanças PDV | `/settings/pdv-scales` | **0–0 de 0** · create Nome*/Modelo/Protocolo **stub** readonly/Ativa · **~4** ✅ |
| Config PDV | `/settings/pdv-settings` | Abas **Financeiro** (8 planos + centro Operacional + toggle) · **Balcão** (AO CONSUMIDOR / Loja física / NFC-e Desabilitado) · **Impressão** (*Obrigado pela preferência!*) · **Salvar** ✅ |
| NCM | `/fiscal/ncms` | **0–0** · Sincronizar + Novo · create **7** campos ✅ |
| Tributações | `/fiscal/tax-groups` | **1–3 de 3** · create fullscreen abas Dados/ICMS/IPI/PIS/COFINS/IBS/Estados · Dados **~4** (Nome/Padrão/Ativo/Descrição) · título create *Grupos tributários* ≠ aba *Tributações* (menor) ✅ |
| ICMS interestadual | `/fiscal/interstate-rates` | **1–10 de 15** · Sincronizar catálogo + Nova alíquota · labels → **UX-041** ⚠️ |
| Modelos contrato | `/fiscal/contract-templates` | **1–3 de 3** · create Nome*/Tipo(Locação)/Conteúdo · **3** ✅ |
| Simulador | `/fiscal/simulator` | 7 presets · R$ **1.000** · SP · Locação móveis · form OK (Simular não reexecutado — Escape fechou overlay→tax-groups) ✅ |
| Boletos | `/financial/boletos` | Empty **0–0** · Pendente baixa / Processar retorno / Gerar remessa **disabled** · link CR ✅ |
| Retenções | `/fiscal/reports/withholdings` | *Relatório de retenções* · IN 1234/PCR/ISS · **Total retido: R$ 0,00** ✅ |

**Quirks R104:** `/settings/extra-fields` 404 (doc/agentes); Escape no simulador (overlay) volta para `tax-groups` (pai do `routePresentation`); UX-041 labels ICMS.

**Estado demo pós-R104:** inalterado.

### Rodada 105 — evidências browser

| Fluxo | Registro | Resultado |
|-------|----------|-----------|
| PDV balcão | `/platform/pdv` | **2 caixas · 1 aberto** · CX01 **Aberto** terminal *Dinheiro R$ 350,00* · CX02 Fechado · Histórico/Parametrização/Cadastro · operador combo com **Junior Calsolari** duplicado ⚠️ |
| Empresas | `/platform/tenants` | **1–2 de 2** (*Junior Calsolari* + *Obra Fácil*) ✅ |
| Empresa create | **Nova empresa** | Identificação + Endereço + 1º admin · **~18** campos → **UX-042** ⚠️ |
| Webhooks | `/platform/webhooks` | **1–1 de 1** · URL example.com ✅ |
| Webhook create | **Novo webhook** | URL*/Evento*/Segredo · **3** campos ✅ |
| Construtor | `/construtor` | **1–3 de 3** telas · link Conexões · Nova tela ✅ |
| Conexões | `/construtor/connections` | Empty **0–0** · create Nome*/URL*/Descrição/Auth/Timeout/Token · **~6** ✅ |
| Assistente IA | `/ai/chat` | **18** ações · conversas recentes (incl. *Mytnice.* / *Buongiorno.*) · Abrir assistente / Nova conversa ✅ |
| Import/export | `/platform/import-export` | Tipo Parceiros/Produtos/Títulos · dropzone · Baixar modelo · Importar **disabled** · 3 links export ✅ |
| Políticas SLA | `/settings/sla-policies` | **1–2 de 2** ✅ |
| SLA create | **Nova política** | Nome + 3 switches + **8** spinbuttons metas · **~12** · sem avançado (admin denso, família UX-040) ⚠️ |

**Quirks R105:** PDV demo deixou CX01 aberto (saldo R$350); operador turno com label duplicado; Construtor cresceu para 3 telas; UX-042 catalogado.

**Estado demo pós-R105:** PDV **CX01 aberto** (vs R104 fechados).

### Rodada 106 — evidências browser

| Fluxo | Registro | Resultado |
|-------|----------|-----------|
| Devoluções | `/operation/returns` | **1–2 de 2** DEV-2+DEV-1 · Tabela/Kanban ✅ |
| Bulk exclusão | Selecionar todos → Excluir | Confirm *"Excluir 2 **devoluçãos**?"* → **UX-027** ⚠️ · Voltar (demo preservada) |
| Faturamento Kanban | `/fiscal/billing` | **Pendente 3** R$**2.015** (LOC-2026-001/LOC-2/LOC-3) ✅ |
| Faturamento Calendário | `?view=calendar` | chips todos **R$ 0,00 (0)** → **UX-030** ⚠️ |
| Contratos Kanban | `/fiscal/contracts?view=kanban` | **Ativo 3** R$2.015 · **Finalizado 6** R$1.017 · **Cancelado 5** R$1.155 · sem error boundary ✅ |
| Documentos fiscais | `/fiscal/documents` | **1–10 de 21** · Rascunho **11** / Emitida **3** / Autorizado **7** · Importar XML + Novo ✅ |
| Locações | `/commercial/rentals` | **1–10 de 25** · Ativo R$**2.015 (3)** · Finalizado 6 · Cancelado 5 ✅ |
| Locação create | **Nova locação** | Overlay **não** abriu via click/`_modal` nesta sessão (automação) — listagem OK |
| Estoque | `/stock` | **1–16 de 16** · Principal **1.025** + Guarulhos **1** · Ajuste/Transferir ✅ |
| Movimentações | `/stock/movements` | **1–20 de 42** · Voltar aos saldos ✅ |

**Quirks R106:** seed movimentações **42** (era 40); UX-027/030 reconfirmados sem regressão; create locação overlay flaky na automação.

**Estado demo pós-R106:** inalterado (exclusão bulk cancelada; PDV CX01 permanece aberto desde R105).

### Rodada 107 — evidências browser

| Fluxo | Registro | Resultado |
|-------|----------|-----------|
| Envios | `/operation/shipments` | **1–1 de 1** · chip Enviado **1** ✅ |
| Envio create | **Novo envio** | Locação + Data + itens · **Modo avançado** colapsado ✅ (W4) |
| Retornos locação | `/operation/rental-returns` | **1–1 de 1** ✅ |
| Retorno create | overlay | Picker locação *"Carregando locações…"* (loading transitório) ✅ |
| Chamados | `/operation/tickets` | **1–6 de 6** · Abertos **6** ✅ |
| Chamado create | **Novo chamado** | Filial*/Cliente*/Assunto*/Descrição + avançado ✅ (W4) |
| Baixas | `/financial/settlements` | **1–10 de 15** (seed cresceu vs R102) ✅ |
| Fluxo caixa | `/financial/cash-flow` | Provisionado **1–20 de 26** ✅ |
| Fluxo Realizado | toggle **Realizado** | Chips ainda *"Entradas/Saídas provisionadas"* → **UX-029** ⚠️ |
| Transferências | `/stock/transfers` | **1–1 de 1** ✅ |
| Transfer create | **Transferir** | Overlay Produto*/Origem*/Destino*/Qtd*/Obs · **Registrar transferência** ✅ |
| Disponibilidade | `/availability` | **1–20 de 31** · período **08–21/09/2026** · presets 7/14/30 · Ver calendário ✅ |

**Quirks R107:** UX-029 reconfirmado; baixas **15**; período disponibilidade deslocou com “hoje” (08/09); create envio/chamado W4 OK.

**Estado demo pós-R107:** inalterado (PDV CX01 permanece aberto desde R105).

### Rodada 108 — evidências browser

| Fluxo | Registro | Resultado |
|-------|----------|-----------|
| Cotações compra | `/operation/purchase-quotes` | Empty **0–0 de 0** · Tabela/Kanban ✅ |
| Cotação create | **Nova cotação** (`?_modal=create`) | Fornecedor* + produto/qtd · **Modo avançado** colapsado · próximo **COT-1** ✅ (W4) |
| Compras | `/operation/purchases` | **1–5 de 5** · Em aberto R$400 (4) + Em andamento R$100 (1) ✅ |
| Compra create | **Nova compra** | **Duas** seções **"Modo avançado"** (emissão/situação + opcionais filial/canal) → **UX-035** ⚠️ · próximo **PC-6** |
| Reservas | `/operation/commitments` | **1–10 de 24** · Ativos **19** / Aguardando **19** / Dependentes retorno **1** / Concluídos **5** ✅ |
| Vistorias | `/operation/inspections` | **1–1 de 1** · **BET-400-001** · Detalhe/Editar/Excluir ✅ |
| Serviços | `/services` | **1–10 de 20** ✅ |
| Serviço create | **Novo serviço** | Nome* + Unidade + **Modo avançado** · abas Detalhes/Valores/Fiscal ✅ (~1–2 1º paint) |
| Relatórios fin. | `/financial/reports` | Cards **DRE gerencial** / **Fluxo de caixa** / **Títulos financeiros** + Abrir ✅ |
| CP create | `/financial/titles/payable?_modal=create` | Overlay W5 OK · avançado Tipo = **Conta a receber** (`receivable`) em rota payable → **UX-033** ⚠️ · listagem **1–7 de 7** |
| Unidades | `/settings/product-units` | **1–10 de 17** · Nova unidade ✅ |

**Quirks R108:** UX-033 e UX-035 reconfirmados sem regressão; cotações de compra sem seed (empty esperado); serviço create enxuto OK.

**Estado demo pós-R108:** inalterado (PDV CX01 permanece aberto desde R105).

### Rodada 109 — evidências browser

| Fluxo | Registro | Resultado |
|-------|----------|-----------|
| Etiquetas | `/settings/product-labels` | **1–3 de 3** · Designer/Imprimir/Editar · Assistente de etiquetas ✅ |
| Produtos | `/products` | **1–20 de 31** ✅ |
| Produto create | `?_modal=create` | Nome* + Categoria + SKU + **Modo avançado** ✅ (~3 1º paint · W2) |
| Filiais | `/branches` | **1–5 de 5** (Campinas…Matriz) ✅ |
| Filial create | **Nova filial** | CNPJ + Razão social* + **Modo avançado** ✅ (~2 · W2) |
| Depósitos | `/settings/warehouses` | **1–5 de 5** · Novo depósito ✅ |
| O.S. Kanban | `/operation/service-orders` | **Em aberto 3** R$150 · OS-1/2/3 ✅ |
| O.S. create | **Nova O.S.** | Form denso (cliente + situação + datas + prioridade + origem + equipamentos + técnicos + itens + transporte/pagamento…) → **UX-036** ⚠️ (~23) |
| Config gerais | `/settings/general` | Dados gerais Empresa/Fuso/Logo + **Salvar** ✅ |
| Aba Notificações | stub | Só copy *"Alertas in-app e e-mail por evento."* → **UX-021** ⚠️ |
| Aba SMTP | stub | Host / Porta **587** / Usuário · sem senha/teste/Salvar → **UX-022** ⚠️ |
| Vendas | `/operation/sales` | **1–10 de 12** · Aprovada R$**1.341 (12)** (seed cresceu vs 11) ✅ |
| Tabelas preço | `/commercial/price-tables` | **1–5 de 5** ✅ |
| Calendário | `/availability` (view calendário) | Dia **8/09** célula aria *12/3/5* vs painel chips **12 / 0 / 2 / 6** → **UX-023** ⚠️ |

**Quirks R109:** UX-036/021/022/023 reconfirmados; vendas **12**; Domínio próprio não reaberto nesta rodada (já R102/UX-032).

**Estado demo pós-R109:** inalterado (PDV CX01 permanece aberto desde R105).

### Rodada 110 — evidências browser

| Fluxo | Registro | Resultado |
|-------|----------|-----------|
| Clientes | `/partners/clients` | **1–20 de 40** ✅ |
| Cliente create | `?_modal=create` | Tipo/CNPJ/Razão + contato (Tel/WhatsApp/**Telefone 2**) + **Endereço principal** (CEP…IBGE) + Modo avançado → **UX-037** ⚠️ (~15) |
| Leads | `/partners/leads` | **1–10 de 25** · **Tornar cliente** ✅ |
| Contas a receber | `/financial/titles/receivable` | **1–16 de 16** · Vencidos R$**775 (10)** / A vencer R$**1050 (1)** / Recebidos R$**866 (5)** ✅ |
| Orçamentos | `/commercial/quotations` | **1–10 de 25** · Em aberto R$**8.313 (24)** + Pendente R$**350 (1)** ✅ |
| Orçamento show | ORC-25 Civil Delta | Overlay · R$890 · Em aberto · hint *"complete: Depósito da venda, Forma de pagamento da venda"* → **UX-034** ⚠️ |
| Config Domínio | `/settings/general` aba **Domínio próprio** | Placeholder `erp.suaempresa.com.br` · *Domínio personalizado* · sem **Salvar** → **UX-032** ⚠️ |
| Relatórios financeiros | `/financial/reports` | Hub 3 cards: **DRE gerencial** / **Fluxo de caixa** / **Títulos financeiros** + Abrir ✅ |
| Plano de contas | `/settings/chart-of-accounts` | **1–15 de 15** · Nova conta ✅ (UX-001 OK) |

**Quirks R110:** UX-037/034/032 reconfirmados sem regressão; `_modal=convert-quotation&_record=ORC-25` (número) fica em *Carregando dados…* — usar UUID; `/settings/custom-domain` → **404** (aba em `/settings/general`).

**Estado demo pós-R110:** inalterado (PDV CX01 permanece aberto desde R105).

### Rodada 111 — evidências browser

| Fluxo | Registro | Resultado |
|-------|----------|-----------|
| Contas a pagar | `/financial/titles/payable` | **1–7 de 7** · Vencidos R$**1.298 (6)** / Pagos R$**350 (1)** ✅ |
| CP create | `?_modal=create` + Modo avançado | Essencial enxuto (Parceiro/Desc/Valor/Venc) · avançado **Tipo = Conta a receber** → **UX-033** ⚠️ |
| Compras | `/operation/purchases` | **1–5 de 5** · Em aberto R$**400 (4)** + Em andamento R$**100 (1)** ✅ |
| Compra create | Nova compra | **2×** heading *Modo avançado* (emissão/situação + opcionais filial) → **UX-035** ⚠️ |
| Formas pagamento | `/settings/payment-methods` | **1–6 de 6** · Nova forma **~13** campos sem avançado → **UX-038** ⚠️ |
| Situações | `/settings/statuses` | **1–10 de 97** · Nova situação **~10** (Módulo…+switches) sem avançado → **UX-040** ⚠️ |
| Naturezas | `/fiscal/operation-natures` | **1–5 de 5** · CTA **"Novo tributação"** → **UX-024** ⚠️ |
| ICMS | `/fiscal/interstate-rates` | **1–10 de 15** · sidebar *ICMS interestadual* vs título/aba *Alíquotas ICMS* → **UX-041** ⚠️ |
| Devoluções bulk | `/operation/returns` DEV-1+2 | Confirm *"Excluir 2 **devoluçãos**?"* → **UX-027** ⚠️ · Voltar (demo preservada) |
| Locações | `/commercial/rentals` | **1–10 de 25** · Ativo R$**2.015 (3)** / Finalizado / Cancelado ✅ |

**Quirks R111:** rotas erradas `/settings/operation-natures` e `/fiscal/icms-rates` → **404** público (correto: `/fiscal/operation-natures`, `/fiscal/interstate-rates`); Cadastros sidebar ainda mostra **Contas bancárias** vs Config **Contas financeiras** (**UX-039**); exclusão lote não executada.

**Estado demo pós-R111:** inalterado (PDV CX01 permanece aberto desde R105).

### Rodada 112 — evidências browser

| Fluxo | Registro | Resultado |
|-------|----------|-----------|
| Faturamento Kanban | `/fiscal/billing` | Coluna **Pendente 3** · R$**2.015** (LOC-2026-001 / LOC-2 / LOC-3) ✅ |
| Faturamento listagem | toggle **Ver listagem** | **1–3 de 3** · chips *A gerar hoje/mês / A vencer / Faturados / Bloqueados* todos **R$ 0 (0)** → **UX-030** ⚠️ (ampliado: não só calendário) |
| Faturamento calendário | **Ver calendário** | Mesmos chips **0**; toggle listagem ↔ calendário OK |
| Fluxo de caixa | `?view=realizado` | **Realizado** ativo · **1–15 de 15** · chips ainda *"Entradas/Saídas provisionadas"* → **UX-029** ⚠️ |
| Empresas create | `/platform/tenants?_modal=create` | Identificação + Endereço + 1º admin · **~18** campos · sem Modo avançado → **UX-042** ⚠️ |
| Documentos fiscais | `/fiscal/documents` | **1–10 de 21** · Rascunho **11** / Emitida **3** / Autorizado **7** ✅ |
| Contratos | `/fiscal/contracts` | **1–10 de 25** · Tabela/Kanban ✅ |
| Contas financeiras | `/settings/financial-accounts` | **1–3 de 3** (Caixa Filiais / Conta Corrente / Poupança · R$**15.406**) · Cadastros=*Contas bancárias* ≠ Config=*Contas financeiras* → **UX-039** ⚠️ |
| Boletos | `/financial/boletos` | Empty **0–0 de 0** · CTA Contas a receber · `/settings/boleto` → **404** (rota correta) ✅ |
| PDV | `/platform/pdv` | **2 caixas · 1 aberto** · CX01 Aberto · Dinheiro R$**350** · terminal ativo ✅ |

**Quirks R112:** UX-030 agora evidenciado na **listagem** (chips KPI desconectados do dataset em todas as views); `/settings/boleto` 404 público (correto `/financial/boletos`); PDV CX01 segue aberto desde R105.

**Estado demo pós-R112:** inalterado (PDV CX01 permanece aberto desde R105).

### Rodada 113 — evidências browser

| Fluxo | Registro | Resultado |
|-------|----------|-----------|
| CP create | `/financial/titles/payable?_modal=create` | Essencial enxuto (Parceiro/Desc/Valor/Venc) · avançado **Tipo = Conta a receber** → **UX-033** ⚠️ |
| O.S. create | `/operation/service-orders?_modal=create` | Form denso (situação/datas/prioridade/centro + origem + equipamentos + técnicos + itens…) · avançado só filial/canal → **UX-036** ⚠️ |
| Retenções | `/fiscal/reports/withholdings` | *Total retido: R$ 0,00* · empty período ✅ |
| Conciliação | `/platform/bank-reconciliation` | Dropzone OFX + **Importar OFX** ✅ |
| Baixas | `/financial/settlements` | **1–15 de 15** (incl. Audit R87a/b, VEN-12…) ✅ |
| Chamados | `/operation/tickets` | **1–6 de 6** · Abertos **6** ✅ |
| Chamado create | `?_modal=create` | Filial* + Cliente* + Assunto* + Descrição + Modo avançado (W4) ✅ |
| Simulador | `/fiscal/simulator` | Presets + Valor/UF/grupo · **Simular** → *Calculando…* ✅ · `/fiscal/tax-simulator` → **404** |
| Disponibilidade | calendário dia **8/09** | Célula *12 / 3 indisp. / 5 risco* ≠ painel *12 / 0 / **2** / **6*** → **UX-023** ⚠️ |
| Transferências | `/stock/transfers` | **1–1 de 1** · CTA **Transferir** · links Saldos/Movimentações ✅ |

**Quirks R113:** UX-033/036/023 sem regressão; rota errada `/fiscal/tax-simulator` → 404 (correto `/fiscal/simulator`); chamado create mantém Filial no essencial (aceitável W4).

**Estado demo pós-R113:** inalterado (PDV CX01 permanece aberto desde R105).

### Rodada 114 — evidências browser

| Fluxo | Registro | Resultado |
|-------|----------|-----------|
| Cliente create | `/partners/clients?_modal=create` | Tipo/CNPJ/Razão + Tel/WhatsApp/Tel2 + **Endereço principal** (CEP…IBGE) + Modo avançado → **UX-037** ⚠️ (~15) |
| Compra create | `/operation/purchases?_modal=create` | **2×** heading *Modo avançado* (emissão/situação + opcionais filial) → **UX-035** ⚠️ · lista **1–5 de 5** |
| Config Notificações | `/settings/general` aba | Só copy *"Alertas in-app e e-mail por evento."* → **UX-021** ⚠️ |
| Config SMTP | aba SMTP | Host / Porta **587** / Usuário · sem senha/teste/Salvar → **UX-022** ⚠️ |
| Natureza create | `/fiscal/operation-natures?_modal=create` | CTA picker **"Novo tributação"** → **UX-024** ⚠️ |
| Forma pagamento | `/settings/payment-methods?_modal=create` | **~13** campos (Nome…PDV/boleto) sem avançado → **UX-038** ⚠️ · Cadastros ainda *Contas bancárias* (**UX-039**) |
| Envios | `/operation/shipments` | **1–1 de 1** · Enviado **1** ✅ |
| Envio create | `?_modal=create` | Locação* + Data + itens + Modo avançado (filial/depósito) — W4 ✅ |
| Vendas | `/operation/sales` | **1–10 de 12** · Aprovada R$**1.341 (12)** ✅ |

**Quirks R114:** família densos/stubs (037/035/021/022/024/038) estável; envio create permanece referência W4.

**Estado demo pós-R114:** inalterado (PDV CX01 permanece aberto desde R105).

### Rodada 115 — evidências browser

| Fluxo | Registro | Resultado |
|-------|----------|-----------|
| Faturamento calendário | `/fiscal/billing` | chips todos **R$ 0 (0)** → **UX-030** ⚠️ |
| Faturamento listagem | **Ver listagem** | **1–3 de 3** (LOC-2026-001 / LOC-2 / LOC-3) · mesmos chips **0** → **UX-030** ⚠️ |
| Fluxo caixa | `?view=realizado` | **1–15 de 15** · chips ainda *"Entradas/Saídas provisionadas"* → **UX-029** ⚠️ |
| Domínio próprio | `/settings/general` aba | Placeholder `erp.suaempresa.com.br` · *Domínio personalizado* · sem **Salvar** → **UX-032** ⚠️ |
| Situação create | `/settings/statuses?_modal=create` | Módulo/Cor/Chave/Rótulo/Ordem + 5 switches · **~10** sem avançado → **UX-040** ⚠️ · **97** regs |
| ICMS | `/fiscal/interstate-rates` | **1–15 de 15** · sidebar *ICMS interestadual* vs título/aba *Alíquotas ICMS* → **UX-041** ⚠️ |
| Devoluções bulk | DEV-1+2 | Confirm *"Excluir 2 **devoluçãos**?"* → **UX-027** ⚠️ · **Voltar** (demo preservada) |
| Retornos locação | `/operation/rental-returns` | **1–1 de 1** (LOC-ROM-DEMO-001) ✅ |
| Reservas | `/operation/commitments` | **1–10 de 24** · Ativos **19** · `/operation/reservations` → **404** |

**Quirks R115:** rota errada `/operation/reservations` → 404 (correto `/operation/commitments`); UX-030/029/032/040/041/027 sem regressão.

**Estado demo pós-R115:** inalterado (PDV CX01 permanece aberto desde R105).

### Rodada 116 — evidências browser

| Fluxo | Registro | Resultado |
|-------|----------|-----------|
| CP create | `/financial/titles/payable?_modal=create` | Avançado **Tipo = Conta a receber** → **UX-033** ⚠️ |
| Converter ORC-25 | UUID `01a079b7-…` · CTA Converter | Modal exige **Depósito *** + **Forma de pagamento *** → **UX-034** ⚠️ |
| O.S. create | `/operation/service-orders?_modal=create` | Denso ~23 (Cliente + Dados O.S. + origem + equipamento + técnicos + itens + transporte/pagamento) · avançado só filial/canal/vendedor → **UX-036** ⚠️ |
| Cliente create | `/partners/clients?_modal=create` | ~15 (contato + Endereço principal) · **1–20 de 40** → **UX-037** ⚠️ |
| Nova empresa | `/platform/tenants?_modal=create` | ~18 sem avançado (ID + PF + endereço + admin) · **1–2 de 2** → **UX-042** ⚠️ |
| Contas financeiras | `/settings/financial-accounts` | Sidebar *Contas bancárias* vs título/aba *Contas financeiras* · **1–3 de 3** → **UX-039** ⚠️ |
| Webhooks | `/platform/webhooks` | **1–1 de 1** (`example.com/webhooks/gestaohub`) ✅ |
| Movimentações | `/stock/movements` | **1–20 de 42** · link ← Voltar aos saldos ✅ |
| Centros de custo | `/settings/cost-centers` | **1–4 de 4** ✅ |
| SLA create | `/settings/sla-policies?_modal=create` | Nome + 3 switches + 8 spins (~12) · **1–2 de 2** ✅ (denso aceitável p/ política) |
| Hub relatórios | `/financial/reports` | Cards DRE / Fluxo / Títulos ✅ |

**Quirks R116:** `/commercial/service-orders` → **404** (correto `/operation/service-orders`); UX-033/034/036/037/039/042 sem regressão.

**Estado demo pós-R116:** inalterado (PDV CX01 permanece aberto desde R105).

### Rodada 117 — evidências browser

| Fluxo | Registro | Resultado |
|-------|----------|-----------|
| Faturamento calendário | `/fiscal/billing` | chips todos **R$ 0 (0)** → **UX-030** ⚠️ |
| Faturamento listagem | **Ver listagem** | **1–3 de 3** (LOC-2026-001 / LOC-2 / LOC-3) · chips **0** → **UX-030** ⚠️ |
| Fluxo caixa | **Realizado** | **1–15 de 15** · chips *"Entradas/Saídas provisionadas"* → **UX-029** ⚠️ |
| Compra create | `?_modal=create` | **2×** "Modo avançado" (emissão/situação + filial/canal) · **1–5 de 5** → **UX-035** ⚠️ |
| Forma pagamento create | `?_modal=create` | ~13 campos sem avançado · **1–6 de 6** → **UX-038** ⚠️ |
| Notificações | `/settings/general` aba | Só copy *Alertas in-app…* → **UX-021** ⚠️ |
| SMTP | mesma tela | Host/Porta **587**/Usuário · sem Salvar → **UX-022** ⚠️ |
| Calendário disp. | `/availability` dia **8/09** | Célula *12 / 3 indisp. / 5 risco* vs painel *12 / 0 / **2** / **6*** → **UX-023** ⚠️ |
| Natureza create | `/fiscal/operation-natures?_modal=create` | Botão **"Novo tributação"** → **UX-024** ⚠️ · **1–5 de 5** |
| Vendas | `/operation/sales` | **1–10 de 12** · Aprovada **12** · R$1.341 ✅ |
| Envios | `/operation/shipments` | **1–1 de 1** Enviado (LOC-ROM-DEMO-001) ✅ |

**Quirks R117:** `/commercial/availability` → **404** (correto `/availability`); UX-030/029/035/038/021/022/023/024 sem regressão.

**Estado demo pós-R117:** inalterado (PDV CX01 permanece aberto desde R105).

### Rodada 118 — evidências browser

| Fluxo | Registro | Resultado |
|-------|----------|-----------|
| CP create | `/financial/titles/payable?_modal=create` | Avançado **Tipo = Conta a receber** · **1–7 de 7** → **UX-033** ⚠️ |
| Devoluções bulk | DEV-1+2 selecionados | Confirm *"Excluir 2 **devoluçãos**?"* → **UX-027** ⚠️ · **Voltar** (demo preservada) |
| Situação create | `/settings/statuses?_modal=create` | ~10 campos sem avançado · **Todos 97** → **UX-040** ⚠️ |
| ICMS | `/fiscal/interstate-rates` | Sidebar *ICMS interestadual* vs título/aba *Alíquotas ICMS* · **1–15 de 15** → **UX-041** ⚠️ |
| Domínio próprio | `/settings/general` aba | Placeholder `erp.suaempresa.com.br` · *Domínio personalizado* · sem Salvar → **UX-032** ⚠️ |
| Baixas | `/financial/settlements` | **1–15 de 15** ✅ |
| Chamados | `/operation/tickets` | **1–6 de 6** · Abertos **6** ✅ |
| PDV | `/platform/pdv` | CX01 **Aberto** · Dinheiro **R$ 350,00** · CX02 Fechado ✅ |

**Quirks R118:** UX-033/027/040/041/032 sem regressão; exclusão bulk não executada.

**Estado demo pós-R118:** inalterado (PDV CX01 permanece aberto desde R105).

### Rodada 119 — evidências browser

| Fluxo | Registro | Resultado |
|-------|----------|-----------|
| O.S. create | `/operation/service-orders?_modal=create` | Denso ~23 · avançado só filial/canal/vendedor · **3** OS → **UX-036** ⚠️ |
| Cliente create | `/partners/clients?_modal=create` | ~15 (contato + Endereço principal) · **1–20 de 40** → **UX-037** ⚠️ |
| Nova empresa | `/platform/tenants?_modal=create` | ~18 sem avançado · **1–2 de 2** → **UX-042** ⚠️ |
| Contas financeiras | `/settings/financial-accounts` | Sidebar *Contas bancárias* vs título/aba *Contas financeiras* · **1–3 de 3** → **UX-039** ⚠️ |
| Locações | `/commercial/rentals` | **1–20 de 25** · Ativo **3** R$2.015 · Finalizado **6** · Cancelado **5** ✅ |
| Contratos Kanban | `/fiscal/contracts` | Ativo **3** / Finalizado **6** / Cancelado **5** (totais batem locações) ✅ |
| Documentos fiscais | `/fiscal/documents` | **1–20 de 21** · Rascunho **11** · Emitida **3** · Autorizado **7** ✅ |
| Contas a receber | `/financial/titles/receivable` | **1–16 de 16** · Vencidos **10** R$775 · A vencer **1** R$1.050 · Recebidos **5** R$866 ✅ |
| Transferências | `/stock/transfers` | **1–1 de 1** · CTA Transferir ✅ |
| Orçamentos (rota errada) | `/commercial/quotes` | **404** público → correto **`/commercial/quotations`** |

**Quirks R119:** UX-036/037/039/042 sem regressão; `/commercial/quotes` → **404** (correto `/commercial/quotations`).

**Estado demo pós-R119:** inalterado (PDV CX01 permanece aberto desde R105).

### Rodada 120 — evidências browser

| Fluxo | Registro | Resultado |
|-------|----------|-----------|
| CP create | `/financial/titles/payable?_modal=create` | Avançado **Tipo = Conta a receber** · **1–7 de 7** → **UX-033** ⚠️ |
| Notificações | `/settings/general` aba | Só copy *Alertas in-app e e-mail por evento.* → **UX-021** ⚠️ |
| SMTP | mesma tela | Host / Porta **587** / Usuário · sem senha, criptografia, teste ou **Salvar** → **UX-022** ⚠️ |
| Domínio próprio | mesma tela | Placeholder `erp.suaempresa.com.br` · *Domínio personalizado* · sem **Salvar** → **UX-032** ⚠️ |
| Faturamento calendário | `/fiscal/billing` | chips todos **R$ 0,00 (0)** → **UX-030** ⚠️ |
| Faturamento listagem | **Ver listagem** | **1–3 de 3** (LOC-2026-001 / LOC-2 / LOC-3) · chips seguem **0** → **UX-030** ⚠️ |
| Fluxo de caixa | **Realizado** | botão ativo, mas chips ainda *Entradas/Saídas provisionadas* → **UX-029** ⚠️ |
| Orçamentos | `/commercial/quotations` | **1–10 de 25** · Em aberto **24** · Pendente **1** ✅ |
| Compra create | `/operation/purchases?_modal=create` | **2x** "Modo avançado" no 1º paint · **1–5 de 5** → **UX-035** ⚠️ |
| Forma pagamento create | `/settings/payment-methods?_modal=create` | **~13** campos sem avançado · **1–6 de 6** → **UX-038** ⚠️ |

**Quirks R120:** UX-033/021/022/032/030/029/035/038 sem regressão; orçamentos corretos em `/commercial/quotations`.

**Estado demo pós-R120:** inalterado (PDV CX01 permanece aberto desde R105).

### Rodada 121 — evidências browser

| Fluxo | Registro | Resultado |
|-------|----------|-----------|
| Baixas | `/financial/settlements` | **1–10 de 15** · CTA **Nova baixa** ✅ |
| Situação create | `/settings/statuses?_modal=create` | ~10 campos sem avançado · **Todos 97** → **UX-040** ⚠️ |
| ICMS | `/fiscal/interstate-rates` | Sidebar *ICMS interestadual* vs aba *Alíquotas ICMS* vs título *Alíquotas interestaduais* · **1–10 de 15** → **UX-041** ⚠️ |
| Chamados | `/operation/tickets` | **1–6 de 6** · Abertos **6** · *Em risco 0* ✅ |
| PDV | `/platform/pdv` | CX01 **Aberto** · Dinheiro **R$ 350,00** · 2 caixas / 1 aberto ✅ |
| Nova empresa | `/platform/tenants?_modal=create` | ~18 sem avançado · **1–2 de 2** → **UX-042** ⚠️ |
| Natureza create | `/fiscal/operation-natures?_modal=create` | CTA **"Novo tributação"** · **1–5 de 5** → **UX-024** ⚠️ |
| Contas a receber | `/financial/titles/receivable` | **1–10 de 16** · Vencidos **10** R$775 · A vencer **1** R$1.050 · Recebidos **5** R$866 ✅ |

**Quirks R121:** UX-024/040/041/042 sem regressão; ICMS voltou a expor título *Alíquotas interestaduais* enquanto a aba segue *Alíquotas ICMS*.

**Estado demo pós-R121:** inalterado (PDV CX01 permanece aberto desde R105).

### Rodada 122 — evidências browser

| Fluxo | Registro | Resultado |
|-------|----------|-----------|
| Reservas | `/operation/commitments` | **1–10 de 24** · Ativos **19** · Aguardando alocação **19** · Dependentes retorno **1** · Concluídos **5** ✅ |
| Retornos locação | `/operation/rental-returns` | **1–1 de 1** · **LOC-ROM-DEMO-001** · Novo/Detalhe/Excluir ✅ |
| Relatórios financeiros | `/financial/reports` | Hub com **DRE gerencial** / **Fluxo de caixa** / **Títulos financeiros** + Abrir ✅ |
| Envios | `/operation/shipments` | **1–1 de 1** · chip **Enviado 1** · **LOC-ROM-DEMO-001** ✅ |
| Vistorias | `/operation/inspections` | **1–1 de 1** · **BET-400-001** · Detalhe/Editar/Excluir ✅ |
| Webhooks | `/platform/webhooks` | **1–1 de 1** · URL `https://example.com/webhooks/gestaohub` ✅ |
| Importação / exportação | `/platform/import-export` | Tipo **Parceiros/Produtos/Títulos** · dropzone CSV · **Baixar modelo** · exports ✅ |
| Serviços | `/services` | **1–10 de 20** · Exportar CSV · **Novo serviço** ✅ |

**Quirks R122:** sem regressões novas; operação e plataforma seguem estáveis nesta amostra.

**Estado demo pós-R122:** inalterado (PDV CX01 permanece aberto desde R105).

### Rodada 123 — evidências browser

| Fluxo | Registro | Resultado |
|-------|----------|-----------|
| Cockpit Geral | `/cockpit` | Prioridades estáveis: **Pagar vencidos 6** / **Receber vencidos 10** / **Envios abertos 1**; KPIs secundários seguem **Parceiros 149** e **Produtos 51** ✅ |
| Vendas | `/operation/sales` | **1–10 de 12** · Aprovada **12** · R$ **1.341,00** ✅ |
| Documentos fiscais | `/fiscal/documents` | **1–10 de 21** · Rascunho **11** · Emitida **3** · Autorizado **7** ✅ |
| Faturamento | `/fiscal/billing` | calendário segue com chips todos **R$ 0,00 (0)** → **UX-030** ⚠️ |
| Orçamentos | `/commercial/quotations` | **1–10 de 25** · Em aberto **24** · Pendente **1** ✅ |
| Locações | `/commercial/rentals` | **1–10 de 25** · Ativo **3** R$2.015 · Finalizado **6** · Cancelado **5** ✅ |
| Contas a pagar | `/financial/titles/payable` | **1–7 de 7** · Vencidos **6** R$1.298 · Pagos **1** R$350 ✅ |
| Fluxo de caixa | `/financial/cash-flow` | **1–10 de 26** · chips ainda *Entradas/Saídas provisionadas* no padrão conhecido → **UX-029** ⚠️ |

**Quirks R123:** sem regressões novas; `UX-029` e `UX-030` permanecem os desvios mais evidentes nesta amostra.

**Estado demo pós-R123:** inalterado (PDV CX01 permanece aberto desde R105).

### Rodada 124 — evidências browser

| Fluxo | Registro | Resultado |
|-------|----------|-----------|
| Config. gerais | `/settings/general` | Empresa + logo + **Salvar configurações** ✅ |
| Notificações | mesma tela | só copy *Alertas in-app e e-mail por evento.* → **UX-021** ⚠️ |
| SMTP | mesma tela | Host / Porta **587** / Usuário · sem senha, criptografia, teste ou **Salvar** → **UX-022** ⚠️ |
| Forma pagamento create | `/settings/payment-methods?_modal=create` | **~13** campos no 1º paint · **1–6 de 6** → **UX-038** ⚠️ |
| Contas financeiras | `/settings/financial-accounts` | sidebar *Contas bancárias* vs título/aba *Contas financeiras* · **1–3 de 3** → **UX-039** ⚠️ |
| Situação create | `/settings/statuses?_modal=create` | ~10 campos sem avançado · **Todos 97** → **UX-040** ⚠️ |
| Nova empresa | `/platform/tenants?_modal=create` | ~18 sem avançado · **1–2 de 2** → **UX-042** ⚠️ |
| ICMS | `/fiscal/interstate-rates` | sidebar *ICMS interestadual* vs aba *Alíquotas ICMS* vs título *Alíquotas interestaduais* · **1–10 de 15** → **UX-041** ⚠️ |

**Quirks R124:** `UX-021`, `UX-022`, `UX-038`, `UX-039`, `UX-040`, `UX-041` e `UX-042` seguem sem regressão.

**Estado demo pós-R124:** inalterado (PDV CX01 permanece aberto desde R105).

### Rodada 125 — pós-implementação plano melhorias UX (browser)

| Fluxo | Registro | Resultado |
|-------|----------|-----------|
| Notificações | `/settings/general` aba | 4 eventos × switches **In-app/E-mail** + **Salvar notificações** → **UX-021** ✅ |
| SMTP | mesma tela aba | Host/Porta/Usuário/**Senha**/Criptografia/Remetente + **Salvar SMTP** → **UX-022** ✅ |
| Domínio próprio | mesma tela aba | `FormAlert` *Domínio personalizado indisponível* (sem campo enganoso) → **UX-032** ✅ |
| CP Novo título | `/financial/titles/payable?_modal=create` | Essencial Parceiro/Descrição/Valor/Vencimento; avançado **Despesa paga agora** (tipo payable inferido) → **UX-033** ✅ |
| Fluxo caixa Realizado | `/financial/cash-flow?view=realizado` | Chips **A receber em aberto** / **A pagar em aberto** (≠ *provisionadas*) → **UX-029** ✅ |
| Faturamento | `/fiscal/billing` | Chip **Pendentes R$ 2.015,00 (3)** alinhado à listagem **1–3 de 3** → **UX-030** ✅ |
| Cliente create | `/partners/clients?_modal=create` | **~6** campos essenciais (Tipo/CNPJ/Razão/E-mail/Tel); Endereço/WhatsApp em Modo avançado → **UX-037** ✅ |
| Contas financeiras | sidebar Cadastros | Label **Contas financeiras** (≠ *Contas bancárias*) → **UX-039** ✅ |
| ICMS interestadual | `/fiscal/interstate-rates` | Aba workspace **ICMS interestadual** + título documento **ICMS interestadual - Gestão Hub** → **UX-041** ✅ |
| Forma pagamento create | `/settings/payment-methods?_modal=create` | **~3** essenciais (Nome/Tipo/Disponível em) + Modo avançado (conta/parcelas/taxas/PDV/boleto) → **UX-038** ✅ |
| Situação create | `/settings/statuses?_modal=create` | **~3** essenciais (Módulo/Rótulo/Chave) + Modo avançado (cor/ordem/switches) → **UX-040** ✅ |
| Nova empresa | `/platform/tenants?_modal=create` | **~6** essenciais (Identificador/PF-PJ/doc/nome/tel/e-mail); endereço+admin em Modo avançado → **UX-042** ✅ |
| O.S. create | `/operation/service-orders?_modal=create` | Cliente + Entrada + equipamento compacto; Situação/prioridade/técnicos em Modo avançado → **UX-036** ✅ |
| Compra create | `/operation/purchases?_modal=create` | Seção **Emissão e situação** (≠ Modo avançado duplicado) + único Modo avançado filial/canal → **UX-035** ✅ |
| Natureza create | `/fiscal/operation-natures?_modal=create` | CTA picker **Nova tributação** (≠ *Novo tributação*) → **UX-024** ✅ |
| Converter ORC-25 | `?_modal=convert-quotation&_record=01a079b7-…` | Copy *Será gerado um pedido de venda*; **Depósito** pré *Filial Campinas* + **Forma** pré *Boleto bancário* (auto-fill única opção) → **UX-034** ✅ parcial |

**Fixes de código (referência):** `GeneralSettings/Index.jsx` (Notif/SMTP/Domínio); `FinancialTitleController` (`defaults.type`); `CashFlowController` (labels); `BillingCycleSummaryService` + `BillingSummaryCards` (chip Pendentes); `PartnerForm`, `ServiceOrderForm`, `PaymentMethodForm`, `StatusForm`, `TenantForm`, `PurchaseCreateForm`, `QuotationConvertForm`; `routeTabs.js`, `newEntityLabel.js`, `InterstateRates/Index.jsx`.

**Testes:** `FinancialTitleRequiredFieldsValidationTest` — create CP expõe `defaults.type=payable` ✅ · `npm run build` ✅.

**Quirks R125:** **UX-034** parcial — modal Converter pré-preenche depósito/forma quando há opção única; create essencial de orçamento ainda não incluía depósito/forma (**corrigido R126**). `_modal=convert-quotation&_record=ORC-25` (número) fica em loading — usar UUID (`01a079b7-5578-7317-a843-70cbc5824be8`). Domínio próprio: alerta *Domínio personalizado ainda não está disponível nesta versão…* (sem campo placeholder).

**Pendências globais inalteradas:** Kanban DnD, CP create via automação (picker parceiro), bulk devoluções exclusão, UX-020/023/025–028/031.

**Estado demo pós-R125:** inalterado (PDV CX01 permanece aberto desde R105).

### Rodada 126 — UX-034 create essencial orçamento (browser)

| Fluxo | Registro | Resultado |
|-------|----------|-----------|
| Orçamento create | `/commercial/quotations?_modal=quotation` | Seção **Operação comercial** no 1º paint: Forma de pagamento + Condição; Depósito inferido quando único (oculto) → **UX-034** ✅ |
| Converter ORC-25 | UUID `01a079b7-…` | Modal com depósito/forma pré-preenchidos (legado sem metadata no show hint) |

**Código:** `CommercialDocumentForm.jsx` — seção Operação comercial; sync `payment_method_id`; defaults em `QuotationCreateForm`/`Create.jsx`.

**Teste:** `UxWave2CommercialCreateTest` — create persiste `warehouse_id` + `metadata.payment_method_id` ✅.

**Quirks R126:** ORC-25 e demais orçamentos criados antes do fix podem manter hint *complete: Depósito/Forma* até editar e salvar; novos orçamentos já nascem com campos de conversão.

**Estado demo pós-R126:** inalterado (PDV CX01 permanece aberto desde R105).

### Rodada 127 — UX-019 toast CP + UX-027 plural devoluções (browser)

| Fluxo | Registro | Resultado |
|-------|----------|-----------|
| CP bulk estorno | 2 quitados manuais (R25 + R27 dup) | Modal *Estornar confirmações em lote?* → **Estornar**; toast **"Pagamentos estornados."** (≠ *Recebimentos…*) → **UX-019** ✅ |
| Devoluções bulk | DEV-1+DEV-2 selecionados | Confirm *"Excluir 2 **devoluções**?"* (≠ *devoluçãos*) → **UX-027** ✅ · **Voltar** (demo preservada) |

**Código:** `SettlementController::bulkReverse` — mensagem por `FinancialTitleType`; `listActions.jsx` — `pluralizeEntityLabel` em bulk delete/cancel.

**Testes:** `Wave5FinancialTest` — estorno lote CP retorna *Pagamentos estornados.* ✅ · `npm run build` ✅.

**Estado demo pós-R127:** inalterado (estorno CP não executado na triagem para preservar chips; plural confirmada sem excluir).

### Rodada 128 — UX-020 cancelar título + UX-028 duplicar sem parceiro (browser)

| Fluxo | Registro | Resultado |
|-------|----------|-----------|
| CR Duplicar Abertura | *Abertura de caixa* → Duplicar título | Overlay **Parceiro** sem asterisco obrigatório; Descrição/Valor/Vencimento pré-preenchidos; alerta informativo → **UX-028** ✅ |
| CR cancelar com baixa | *Abertura de caixa* (em aberto pós-estorno R29) | **Mais ações** sem *Cancelar título* (tem `settlements_count` > 0) → **UX-020** ✅ |

**Código:** `canCancelFinancialTitle` + `settlements_count` na listagem; duplicate `duplicatePartnerOptional` + store com `duplicate_source_id`.

**Testes:** `FinancialTitleRequiredFieldsValidationTest` (7 passed) · `npm run build` ✅.

**Pendências globais:** Kanban DnD, CP create via automação, bulk devoluções exclusão, UX-023/025–026/031.

**Estado demo pós-R128:** inalterado.

### Rodada 129 — UX-023 calendário + UX-025 hub + UX-031 drilldown (browser)

| Fluxo | Registro | Resultado |
|-------|----------|-----------|
| Disponibilidade calendário | `/availability?view=calendar` · dia selecionado | Chips passam a **Resumo do dia selecionado** (contagens por dia = célula) → **UX-023** ✅ |
| Hub `_record` inválido | `?_modal=report&_record=financial-payable` | Modal *Relatório indisponível* + alerta (≠ hang *Carregando…*) → **UX-025** ✅ |
| Cockpit drilldown GET | `/cockpit/drilldown/receivable_overdue` | Modal drilldown abre na carga (≠ só Shift+click) → **UX-031** ✅ |

**Código:** `AvailabilityCalendarMonth` (`displaySummary` por dia); `ReportHubController` + `ReportHub/Index` (erro explícito); `Cockpit/Index` (`setDrilldownOpen` na prop).

**Testes:** `UxSeniorPlanTest` + `ReportCatalogTest` (id inválido) ✅ · `npm run build` ✅.

**Pendências globais:** Kanban DnD, CP create via automação.

**Estado demo pós-R129:** inalterado.

## Rodada 130 — Hub KPIs alinhados ao relatório (UX-026)

| Área | Fluxo | Resultado |
|-------|----------|-----------|
| Hub Vendas | KPI *Vendas* + *Total vendido* | Mesma base de `vendas.vendas` (sale + service_order, **mês atual**) · hint *Mês atual (…)* |
| Hub O.S. | KPI *Ordens* + *OS ativas* | `CommercialDocument` tipo service_order no mês (≠ `OperationalCommitment` global) |
| Hub Auditoria | KPI *Eventos de log* | Contagem no mês (= total do modal `logs.sistema` ao abrir) |
| Relatórios | `CommercialDocumentReportEngine` / `ActivityReportEngine` | Totais usam query completa (≠ cap `per_page` nas linhas exibidas) |

**Código:** `ReportHubMetrics`; `ReportHubTabContent` (`period_label`); engines de relatório.

**Testes:** `ReportCatalogTest` (KPI = runner mês atual) ✅ · `npm run build` ✅ · browser hub Vendas/O.S./Auditoria ✅

**Estado demo pós-R130:** KPIs hub refletem mês corrente alinhados aos relatórios principais.

## Rodada 131 — Bulk devoluções E2E

| Área | Fluxo | Resultado |
|-------|----------|-----------|
| Devoluções | Selecionar DEV-1 + DEV-2 → **Excluir selecionados** | Confirm *Excluir 2 devoluções?* (plural UX-027 ✅) → toast *Devoluções removidas.* |
| Devoluções | Listagem pós-delete | Empty *Nenhuma devolução* · **0–0 de 0** |

**Testes:** `SaleReturnTest` exclusão em lote ✅ · browser ✅

**Estado demo pós-R131:** demo sem devoluções (DEV-1/DEV-2 removidos); recriar via seed ou Nova devolução se necessário.

## Rodada 132 — CP Novo título + SearchSelect + withholding (browser)

| Área | Fluxo | Resultado |
|-------|----------|-----------|
| CP | **Novo título** overlay W5 | Picker Parceiro: **ArrowDown** sem digitar → **~50 opções** pré-carregadas (Agro Máquinas SA …) ✅; busca async *Silva* → 4 resultados ✅ |
| CP | Submit create | *Audit R132 CP create* R$ 150 · Silva Locações · modal fecha · listagem **1–7 de 7** ✅ |
| Backend | Store com campos avançados vazios | Fix `FinancialTitleService::normalizeOptionalAmountFields()` — evita 500 *Column withholding_amount cannot be null* |
| Componente | `SearchSelect` + `asyncSearch` | Query vazia → `localFiltered` (options do backend); com query → `asyncOptions` |

**Código:** `SearchSelect.jsx`; `FinancialTitleService.php`; `FinancialTitleRequiredFieldsValidationTest` (create payable + store).

**Testes:** `FinancialTitleRequiredFieldsValidationTest` ✅ · `npm run build` ✅ · browser CP create ✅

**Estado demo pós-R132:** CP **7 títulos** (+ *Audit R132 CP create*, + *Audit R132 tinker* debug); remover tinker se desejado.

## Rodada 133 — Cockpit drill-down listParams alinhados ao KPI

| Área | Fluxo | Resultado |
|-------|----------|-----------|
| Estoque | KPI **Saldo zerado 1** → Ver listagem | `/stock` **1–1 de 1** (Martelo pneumático saldo 0) — antes **1–16 de 16** ✅ |
| Estoque | `stock_zero` / `stock_reserved` drilldown | `listParams.tql` = `quantity <= 0` / `reserved_quantity > 0` |
| Locações | **Vencendo 7d** drilldown | `listParams.tql` inclui `end_date` entre hoje e +7d |
| Financeiro | **Receber/Pagar — 7 dias** widgets | Scopes `receivable_upcoming_7d` / `payable_upcoming_7d` + `period=custom` start/end |

**Código:** `CockpitDrilldownService.php`; `GeneralCockpitTab.php` (scopes 7d).

**Testes:** `CockpitDrilldownTest` **9 passed** ✅ · browser Saldo zerado → stock **1/1** ✅

**Estado demo pós-R133:** inalterado.

## Rodada 134 — Propostas/Negociações drill-down typed index

| Área | Fluxo | Resultado |
|-------|----------|-----------|
| Cockpit Comercial | **Propostas 0** → Ver listagem | `/commercial/proposals` · aba workspace **Propostas** · **0–0 de 0** (≠ rentals 1–10/25) ✅ |
| Cockpit Comercial | **Negociações 0** | Mesmo padrão via `commercial.negotiations.index` + TQL status abertos |
| Backend | `commercial.documents.index` redirect | Substituído por rotas typed `indexProposals` / `indexNegotiations` |

**Código:** `CommercialDocumentController`; `routes/web.php`; `CockpitDrilldownService`; `routeTabs.js`; `entityPresentation.js`; `commercialDocumentLink.js`.

**Testes:** `CockpitDrilldownTest` **11 passed** ✅ · `npm run build` ✅ · browser Propostas 0 ✅

**Estado demo pós-R134:** inalterado.

## Rodada 135 — CR bulk estorno 2 manuais mesma baixa lote

| Área | Fluxo | Resultado |
|------|-------|-----------|
| CR listagem | Selecionar *Audit R87a* + *Audit R87b* (R$ 100 cada) → **Baixar selecionados** | Modal *Confirmar recebimentos* · **2 título(s) · total a baixar R$ 200,00** · Caixa Filiais + Dinheiro → submit ✅ |
| CR chips pós-baixa | Recebidos / Vencidos | **Recebidos R$ 1.066 (7)** · **Vencidos R$ 575 (8)** ✅ |
| CR bulk estorno | 2 quitados manuais → **Estornar selecionados** | Modal *Estornar confirmações em lote?* → **Estornar** · toast *Recebimentos estornados.* ✅ |
| CR pós-estorno | R87a/b + chips | **Saldo R$ 100,00** em ambos · **Confirmar recebimento** visível · **Recebidos R$ 866 (5)** · **Vencidos R$ 775 (10)** — estado restaurado ✅ |

**Nota R29 vs R87/R135:** barra só **Baixar + Limpar** ao misturar manual + comercial quitado (ex. Abertura + VEN-9) permanece correto; 2 quitados **manuais** da **mesma baixa lote** expõem **Estornar selecionados** conforme matriz bulk.

**Testes:** `Wave5FinancialTest` — novo caso *estorno em lote de dois recebíveis manuais da mesma baixa* ✅ · browser E2E acima ✅

**Estado demo pós-R135:** R87a/b voltaram em aberto (reutilizáveis para próximos retestes).

## Rodada 136 — Cockpit drill-down browser + seed idempotente

| Área | Fluxo | Resultado |
|------|-------|-----------|
| Cockpit Geral | KPI **Receber — vencidos** (10) → clique card `browser_click` | `/financial/titles/receivable` · **1–10 de 10** · chip **Vencidos R$ 775 (10)** ✅ |
| Cockpit Geral | Faixa **Pagar — hoje** (2) → **Abrir lista** `browser_click` | `/financial/titles/payable` · **1–2 de 2** · chip **Vencem hoje R$ 300 (2)** ✅ |
| Seed demo | `DemoConstructionRentalSeeder` 2× consecutivas (estado estável) | 2ª execução completa metas (ex. locações 21→25); **3ª = 2ª** — sem duplicação ✅ |

**Nota:** widgets cockpit usam `<button>` nativo com rótulo acessível (*Receber — vencidos … Ver listagem →* / *Abrir lista*); `browser_click` funciona sem workaround JS (pendência R43–56 **resolvida** para KPIs/faixa prioridades).

**Testes:** `DemoConstructionRentalSeederTest` ✅ · browser acima ✅

**Estado demo pós-R136:** inalterado (títulos *Audit R132* permanecem no CP).

## Rodada 137 — Limpeza demo + cockpit Estoque drill-down

| Área | Fluxo | Resultado |
|------|-------|-----------|
| Demo CP | Remover *Audit R132 tinker* + *Audit R132 CP create* | `tinker` · **2 títulos excluídos** · CP **5 títulos** (era 7) ✅ |
| Cockpit Geral | KPI **Pagar — hoje** pós-limpeza | **R$ 0 (0)** — prioridade *Pagar hoje* sai da faixa; substituída por *Envios abertos* ✅ |
| Cockpit Estoque | **Saldo zerado/negativo 1** → Ver listagem | `/stock` · **1–1 de 1** (Martelo pneumático) ✅ R133 reteste |
| Cockpit Estoque | **Movimentações (7 dias) 42** → Ver listagem | `/stock/movements` · **1–10 de 42** · paginação 5 págs ✅ |

**Nota:** títulos *Audit R87a/b CR lote* mantidos em CR para retestes bulk; limpar manualmente quando não forem mais necessários.

**Testes:** browser E2E acima ✅ · sem alteração de código

**Estado demo pós-R137:** CP **5 títulos**; CR com *Audit R87a/b* em aberto; devoluções **0–0** (pós-R131).

## Rodada 138 — Devoluções cockpit + listParams preventivo

| Área | Fluxo | Resultado |
|------|-------|-----------|
| Cockpit aba **Vendas** | KPI **Devoluções em aberto 0** | Alinhado com demo pós-R131 bulk delete — **não** há desalinhamento KPI≠lista (nota R137 era referência a rodadas anteriores com DEV-1) ✅ |
| Cockpit Vendas | **Devoluções em aberto 0** → Ver listagem `browser_click` | `/operation/returns` · **0–0 de 0** · empty state *Nenhuma devolução* ✅ |
| Cockpit Geral | **Envios abertos 1** → Ver listagem `browser_click` | `/operation/shipments` · **1–1 de 1** · chip **Enviado 1** · LOC-ROM-DEMO-001 ✅ |
| Backend | `sale_returns` drill-down sem `listParams.tql` | Fix: `status NOT IN ("cancelled", "completed")` — alinha listagem ao KPI quando houver devoluções concluídas no banco ✅ |

**Testes:** `CockpitDrilldownTest` (*devoluções em aberto alinha listParams ao KPI*) ✅ · browser E2E acima ✅

**Estado demo pós-R138:** devoluções **0**; fix preventivo em `CockpitDrilldownService` (sem alteração de dados demo).

## Rodada 139 — Limpeza CR Audit R87 + cockpit drill-downs multi-aba

| Área | Fluxo | Resultado |
|------|-------|-----------|
| Demo CR | Remover *Audit R87a CR lote* + *Audit R87b CR lote* (pós-reteste bulk R135) | `tinker` · **2 títulos excluídos** · CR aberto **9** (era 11) ✅ |
| Cockpit Geral | KPI **Receber — vencidos** pós-limpeza | **R$ 575 (8)** — era R$ 775 (10) ✅ |
| Cockpit Geral | **Receber vencidos 8** → Ver listagem | `/financial/titles/receivable` · **1–8 de 8** · chip **Vencidos R$ 575 (8)** ✅ |
| Cockpit Geral | **Locações ativas 3** → Ver listagem | `/commercial/rentals` · **1–3 de 3** · chip **Ativo R$ 2.015 (3)** · LOC-2/3/2026-001 ✅ |
| Cockpit Comercial | **Orçamentos abertos 25** → Ver listagem | `/commercial/quotations` · **1–10 de 25** · chips **Em aberto 24** + **Pendente 1** ✅ |
| Cockpit Comercial | **Propostas 0** → Ver listagem (reteste R134) | `/commercial/proposals` · **0–0 de 0** — typed index ✅ |
| Cockpit Operação | **Retornos abertos 1** → Ver listagem | `/operation/rental-returns` · **1–1 de 1** · **LOC-ROM-DEMO-001** ✅ |

**Nota:** títulos manuais de auditoria restantes só no CP (*Audit R27/R34/R59/R88 dup/R25*).

**Testes:** browser E2E acima ✅ · sem alteração de código

**Estado demo pós-R139:** CR **9 abertos** (8 vencidos); CP **5 títulos**; devoluções **0**; envios/retornos abertos **1** cada.

## Rodada 140 — Cockpit drill-downs Locações, Fiscal e Operação

| Área | Fluxo | Resultado |
|------|-------|-----------|
| Cockpit Locações | **Vencendo (7 dias) 1** → Ver listagem | `/commercial/rentals` · **1–1 de 1** · LOC-3 · chip **Ativo R$ 890 (1)** ✅ |
| Cockpit Locações | **Parcialmente enviadas 5** → Ver listagem | `/commercial/rentals` · **1–5 de 5** · LOC-DEMO-PARTIALLY_SHIPPED-01…05 ✅ |
| Cockpit Locações | **Parcialmente retornadas 5** → Ver listagem | `/commercial/rentals` · **1–5 de 5** · LOC-DEMO-PARTIALLY_RETURNED-01…05 ✅ |
| Cockpit Fiscal | **NF pendente emissão 11** → Ver listagem | `/fiscal/documents` · **1–10 de 11** · chip **Rascunho R$ 5.150 (11)** ✅ |
| Cockpit Fiscal | **Ciclos a faturar 3** → Ver listagem | `/fiscal/billing` · chip **Pendentes R$ 2.015 (3)** ✅ |
| Cockpit Fiscal | **Vencendo no mês 0** → Ver listagem | `/fiscal/billing` · **0–0 de 0** — KPI zero alinhado ✅ |
| Cockpit Operação | **Vistorias pendentes 1** → Ver listagem | `/operation/inspections` · **1–1 de 1** · BET-400-001 ✅ |

**Testes:** browser E2E acima ✅ · sem alteração de código

**Estado demo pós-R140:** inalterado em relação à R139 (CR **9**; CP **5**; ciclos pendentes **3**; NF rascunho **11**; parcialmente enviadas/retornadas **5** cada).

## Rodada 141 — Cockpit drill-downs Financeiro, O.S. e Atendimentos

| Área | Fluxo | Resultado |
|------|-------|-----------|
| Cockpit Financeiro | **Pagar — vencidos 5** → Ver listagem | `/financial/titles/payable` · **1–5 de 5** · chip **Vencidos R$ 948 (5)** · *Audit R27/R34/R59/R88 dup/R25* ✅ |
| Cockpit Financeiro | **Receber — a vencer 1** → Ver listagem | `/financial/titles/receivable` · **1–1 de 1** · chip **A vencer R$ 1.050 (1)** · LOC-2026-001 ✅ |
| Cockpit Financeiro | **Recebidos 5** → Ver listagem | `/financial/titles/receivable` · **1–5 de 5** · chip **Recebidos R$ 866 (5)** · VEN-5/8/9/11/12 ✅ |
| Cockpit O.S. | **Sem prazo 3** → Ver listagem | `/operation/service-orders` · **1–3 de 3** · chip **Em aberto R$ 150 (3)** · OS-1/2/3 ✅ |
| Cockpit Atendimentos | **Chamados abertos 6** → Ver listagem | `/operation/tickets` · **1–6 de 6** · chip **Abertos: 6** · CH-1…6 ✅ |

**Nota:** aba Financeiro usa scopes distintos da aba Geral (*Receber — 7 dias* vs *Receber — a vencer*); KPIs zero (Pagar hoje, Pagos, SLA em risco) não retestados nesta rodada — padrão 0–0 já validado em R140.

**Testes:** browser E2E acima ✅ · sem alteração de código

**Estado demo pós-R141:** inalterado (CR **9** abertos; CP **5**; chamados abertos **6**; O.S. sem prazo **3**).

## Rollout UX Senior — sistema inteiro

Método canônico: [`docs/17-guia-implementacao-agentes.md` §17](17-guia-implementacao-agentes.md).

| Onda | Escopo | Status | Referência implementada |
|------|--------|--------|-------------------------|
| **UX-W0** | Blockers + regressões | ✅ | CR sem presets duplicados; locação create enxuto |
| **UX-W1** | Parceiros (6 papéis ativos; avalista/proprietário **removidos R68**) | ✅ | `PartnerForm` — create **~6** campos + Modo avançado (R125) |
| **UX-W2** | Produto, filial, depósito | ✅ | `ProductForm`, `BranchForm` |
| **UX-W3** | Venda, orçamento, O.S. | ✅ | `CommercialDocumentForm` + contexto O.S. colapsado |
| **UX-W4** | Compras, envios, tickets | ✅ | `ShipmentCreateForm`, `TicketCreateForm` |
| **UX-W5** | CP, baixas, boletos | ✅ | `FinancialTitleCreateForm` |
| **UX-W6** | Fiscal, settings, plataforma | ✅ | Billing sem presets duplicados |

### Matriz de forms pesados (campos 1º paint — create)

| Form | Rota exemplo | Baseline | Meta W* | Impl |
|------|--------------|----------|---------|------|
| `PartnerForm` | `/partners/clients` | 21 | ≤6 (W1) | ✅ |
| `ProductForm` | `/products` | ~8 visíveis | ≤4 (W2) | ✅ |
| `CommercialDocumentForm` | `/operation/sales` | ~8 | ≤6 (W3) | ✅ |
| `CommercialDocumentForm` | `/operation/service-orders` | ~19 → **~6** essencial | ≤6 (W3) | ✅ R125 |
| `RentalQuickForm` | `/commercial/rentals` | 14 → **3** | ≤6 (W0) | ✅ |
| `FinancialTitleCreateForm` | CR/CP | a auditar | ≤6 (W5) | ✅ |
| `TicketCreateForm` | `/operation/tickets` | ~12 | ≤6 (W4) | ✅ |
| `ShipmentCreateForm` | `/operation/shipments` | ~10 | ≤6 (W4) | ✅ |
| `BranchForm` | `/branches` | 8 → **2** | ≤4 (W2) | ✅ |
| `PaymentMethodForm` | `/settings/payment-methods` | ~13 → **~3** | ≤6 (W6) | ✅ R125 |
| `StatusForm` | `/settings/statuses` | ~10 → **~3** | admin | ✅ R125 |
| `TenantForm` | `/platform/tenants` | ~18 → **~6** | plataforma | ✅ R125 |
| `PurchaseCreateForm` | `/operation/purchases` | 2× avançado → **Emissão e situação** | W4 | ✅ R125 |
| `AssetForm` | produto/bens | ~6 | ≤4 (W2) | ✅ |

**Como executar:** 1 PR = 1 onda (ou subconjunto coerente, ex. só `PartnerForm` create). Agente lê §17 → audita browser → implementa → retesta → atualiza coluna Impl.
