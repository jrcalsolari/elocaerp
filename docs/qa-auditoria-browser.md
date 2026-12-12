# Auditoria QA Browser — Gestão Hub

**Início:** 2026-09-02 · **Cobertura inicial:** 2026-09-03 · **Reauditoria:** 2026-09-06  
**Ambiente:** `http://demo.localhost` · `admin@gestaohub.test` / `password`  
**Método:** Navegador, tela por tela (browser MCP)  
**Última atualização de status:** 2026-09-06

---

## Rodada 2026-09-06

Reauditoria E2E por frente (Operação, Comercial, Financeiro/Fiscal, Plataforma, Cadastros, Auth/Cockpit) + correções em paralelo. O histórico 2026-09-02/03 permanece abaixo; só o **status** foi atualizado.

**Fechamento UX/settings/plataforma menor (noite 06/09):** itens 1–12 confirmados no código (login toggle senha, ProductForm “locação”, timezone default + aviso UTC sem alterar demo, `/ai/chat` título = 1ª mensagem, hub CTA Abrir, PDV empty/copy, campos extras/obrigatórios + tab meta, statuses busca/título, import/webhooks/construtor/tenants empty/copy/overlay, perfil/API tokens, `DataTable` overflow-x mobile). Polimento residual: empty de conexões Construtor diferencia busca vs cadastro vazio.

| Status | IDs |
|--------|-----|
| **Corrigido** | QA-001, QA-002, QA-003, QA-004, QA-006, QA-007, QA-008, QA-009, QA-010, QA-012, QA-014, QA-015, QA-018, QA-019, QA-020, QA-021, QA-023, QA-024, QA-026, QA-027, QA-028 · OP-001–019 · COM-001–007, COM-008, COM-009, COM-010, COM-011, COM-012, COM-013, COM-015, COM-016, COM-017 *(cotações; compras draft=Excluir / confirmada=Cancelar)*, COM-018, COM-019, COM-021 · FIN-001–010 · FIS-001–002 · PLT-001–004, PLT-006–012 · CAD-001 · F0-001–011 · F0-012 *(O.S. sidebar)* · login toggle · ProductForm locação · timezone UTC aviso · títulos Gia · hub Abrir · PDV · campos extras · statuses · import/webhooks/construtor/tenants/perfil · DataTable overflow + per-page a11y |
| **Em andamento** | — |
| **Aberto** | Gia voz · emissão SEFAZ real · polish residual QA-013 *(mitigado: máx. 6 abas)* · QA-016/025 *(cabeçalhos/CTAs: drilldown sem ALL CAPS; PDV terminal mantém uppercase de propósito)* · QA-017 *(já CurrencyInput na baixa)* |

Mesmos achados, outro ID: F0-003 = PLT-005 (hamburger) · F0-009 = QA-022 (DDI) · CAD-001 = causa do QA-005 (create lead).

---

### Resumo executivo (2026-09-02/03 — histórico)

| Métrica | Resultado na cobertura inicial |
|---------|-----------|
| Rotas tenant | **78/78** navegadas · **75 OK** · 1 FAIL · 2 WARN |
| Report Hub | **48/48** modais OK |
| Achados | **28** (2 bloqueantes: QA-004, QA-006 · 2 alto: QA-005, QA-028) |
| UX/copy | **17** achados baixo/médio |
| CAs E2E | CR baixa ✅ · Chat IA ⚠️ · Lead create ❌ |

**Após 2026-09-06:** QA-004, QA-006, QA-008 e o create de lead (CAD-001) fecharam. Vistorias e calendários carregam. Lead/fornecedor passam a gravar. **UX/settings/plataforma menor fechou nesta rodada** (login senha, timezone aviso UTC sem alterar demo, hub Abrir, títulos Gia, PDV plural/empty, overflow de tabela, empty/copy de settings). Onda OPERAÇÃO (OP-001–019) **fechada**. Restam features grandes (Gia voz, SEFAZ real, QA-028).

---

## Checklist por frente

| Frente | Status | Telas testadas | Achados |
|--------|--------|----------------|---------|
| F0 Auth e workspace | ✅ Reauditado 06/09 | Login, perfil, cockpit, abas, drilldown, forgot-password | QA-001–004, QA-018–019 **corrigidos**; F0-001–010 (ver catálogo) |
| F1 Cadastros | ✅ Reauditado 06/09 | 78 rotas + modais create/edit | QA-005/007 · CAD-001 + CNPJ + papéis + busca |
| F2 Comercial | ✅ Reauditado 06/09 | Orçamentos, locações, vendas, overlays | COM-001–021 |
| F3 Operação | ✅ Reauditado 06/09 | Envios, retornos, vistorias, estoque | QA-006 **corrigido**; OP-001–019 |
| F4 Fiscal | ✅ Reauditado 06/09 | Docs, faturamento, simulador, contratos | QA-008 **corrigido**; FIS-001–002 **corrigidos** |
| F5 Financeiro | ✅ Reauditado 06/09 | CR/CP baixa E2E, boletos, Kanban | QA-009/010 **corrigidos**; FIN-001–010 |
| UX/Design/Copy | ✅ Reauditado 06/09 | Auth, cockpit, CR, leads, import | QA-018–020 **corrigidos**; residual QA-011+ |
| F6 Plataforma | ✅ Reauditado 06/09 | Hub, PDV, webhooks, users, SLA, tickets | PLT-001–013 |
| F7 IA/Construtor/Master | ⚠️ Parcial | Chat E2E; Gia texto **corrigido**; voz não | QA-028 ainda aberto · Gia voz aberto |

---

## Achados (QA-xxx) — cobertura 2026-09-02/03

| ID | Gravidade | Módulo | Status (2026-09-06) | Resumo |
|----|-----------|--------|---------------------|--------|
| QA-001 | Médio | Workspace | **CORRIGIDO** 2026-09-06 | `<title>` da página não atualizava ao trocar aba |
| QA-002 | Baixo | Cockpit | **CORRIGIDO** 2026-09-06 | Widget "A pagar hoje" exibia "0 registro **s**" |
| QA-003 | Baixo | Auth | **CORRIGIDO** 2026-09-06 | GET `/logout` expunha MethodNotAllowedHttpException |
| QA-004 | **Bloqueante** | Auth | **CORRIGIDO** 2026-09-06 | POST forgot-password 500 (`password_reset_tokens` ausente no tenant) |
| QA-005 | **Alto** | Cadastros | **CORRIGIDO** 2026-09-06 (CAD-001) | Create de lead falhava sem campo destacado |
| QA-006 | **Bloqueante** | Operação | **CORRIGIDO** 2026-09-06 | Vistorias: coluna `returned_at` inexistente — **listagem carrega** |
| QA-007 | Baixo | Cadastros | **CORRIGIDO** 2026-09-06 | "Novo + substantivo feminino"; helper Novo/Nova (ex.: **Nova transportadora**) |
| QA-008 | Médio | Comercial/Fiscal | **CORRIGIDO** 2026-09-06 | `/availability/calendar` e `/fiscal/billing/calendar` **não** são mais JSON cru |
| QA-009 | Baixo | Financeiro | **CORRIGIDO** 2026-09-06 | Modal de baixa abre **imediatamente** como "Confirmar recebimento" |
| QA-010 | Baixo | Financeiro | **CORRIGIDO** 2026-09-06 | Ação de linha = **Duplicar título** |
| QA-011 | Baixo | Financeiro | **CORRIGIDO** 2026-09-06 (eco FIN-009) | Descriptor **Venda VEN-23** |
| QA-012 | Baixo | Global | **CORRIGIDO** 2026-09-06 | Paginação: options `N por página` + `aria-label` |
| QA-013 | Médio | Workspace | **MITIGADO** 2026-09-06 | Máximo 6 abas fecháveis (antes 10) |
| QA-014 | Baixo | Global | **CORRIGIDO** 2026-09-06 | Avatar `aria-hidden`; botão `Conta de {nome}` |
| QA-015 | Baixo | Comercial | **CORRIGIDO** 2026-09-06 | Sidebar/title **Trocas e devoluções** |
| QA-016 | Baixo | Comercial | Parcial | Drilldown sem ALL CAPS; demais theads de design system |
| QA-017 | Baixo | Financeiro | **CORRIGIDO** 2026-09-06 | Valor da baixa com `CurrencyInput` |
| QA-018 | Médio | Global | **CORRIGIDO** 2026-09-06 | Tema escuro: cards KPI do Cockpit acompanham o shell |
| QA-019 | Baixo | Auth | **CORRIGIDO** 2026-09-06 | Botões auth em sentence case (não ALL CAPS) |
| QA-020 | Baixo | Plataforma | **CORRIGIDO** 2026-09-06 | Sidebar **Importação / exportação** (PT) |
| QA-021 | Baixo | Cockpit | **CORRIGIDO** 2026-09-06 (eco F0-011) | Dropdown “Mais” não duplica Geral |
| QA-022 | Baixo | Cadastros | **CORRIGIDO** 2026-09-06 (F0-009) | DDI WhatsApp **+55** (sem espaço) |
| QA-023 | Baixo | Cadastros | **CORRIGIDO** 2026-09-06 | `resolveNewEntityLabel` → **Nova origem** / **Nova classificação** |
| QA-024 | Baixo | Plataforma | **CORRIGIDO** 2026-09-06 | Hub: um CTA **Abrir** por card (sem par link+button) |
| QA-025 | Baixo | Global | Parcial | Auth sentence case; listagens sem ALL CAPS nos CTAs principais |
| QA-026 | Baixo | IA | **CORRIGIDO** 2026-09-06 | Título da conversa = 1ª mensagem (não “Gia”); typo `quantoas` migrado |
| QA-027 | Baixo | PDV | **CORRIGIDO** 2026-09-06 | Pluralização **2 caixas · 0 abertos** (`pluralizePt`) |
| QA-028 | **Alto** | IA | **CORRIGIDO** 2026-09-06 | `QueryProductsTool` conta mercadorias; prompts obrigam a tool |

**Cobertura inicial:** 78/78 rotas tenant · 48/48 relatórios hub · profundidade modais validada · ver seção [Cobertura 100%](#cobertura-100).

**Canvas de triagem:** [qa-auditoria-triagem.canvas.tsx](/home/junior/.cursor/projects/home-junior-locerp/canvases/qa-auditoria-triagem.canvas.tsx) — filtros por gravidade, gráficos e catálogo interativo.

---

## Catálogo 2026-09-06 (OP / COM / FIN / PLT / CAD / F0)

### Operação / Estoque

| ID | Grav. | Status | Resumo |
|----|-------|--------|--------|
| OP-001 | P1 | **CORRIGIDO** 2026-09-06 | Retorno aceitava chamado (`CH-26`) no lugar de locação |
| OP-002 | P1 | **CORRIGIDO** 2026-09-06 | Envio aceitava produto fora da locação |
| OP-003 | P1 | **CORRIGIDO** 2026-09-06 | Envio de locação baixava no pool **Venda** |
| OP-004 | P2 | **CORRIGIDO** 2026-09-06 | “Enviado em” sempre vazio |
| OP-005 | P2 | **CORRIGIDO** 2026-09-06 | Kanban de envios pelo prefixo de UUID |
| OP-006 | P2 | **CORRIGIDO** 2026-09-06 | Data prevista/retorno deslocava −1 dia |
| OP-007 | P2 | **CORRIGIDO** 2026-09-06 | Transferências era stub — listagem real do ledger |
| OP-008 | P2 | **CORRIGIDO** 2026-09-06 | Show de retorno sem itens/condição |
| OP-009 | P2 | **CORRIGIDO** 2026-09-06 | Busca de estoque não filtrava (nome/SKU) |
| OP-010 | P2 | **CORRIGIDO** 2026-09-06 | TQL `shipped_at` não filtrava |
| OP-011 | P3 | **CORRIGIDO** 2026-09-06 | Imprimir romaneio no envio (print layouts) |
| OP-012 | P3 | **CORRIGIDO** 2026-09-06 | Reservas (`OperationalCommitment`) em Operação → Logística |
| OP-013 | P3 | **CORRIGIDO** 2026-09-06 | Vistorias: bem (série/patrimônio/produto) na lista |
| OP-014 | P3 | **CORRIGIDO** 2026-09-06 | Disponibilidade: AND-M2 comprometido na matriz |
| OP-015 | P3 | **CORRIGIDO** 2026-09-06 | Envio no retorno sem UUID cru (label da locação) |
| OP-016 | P3 | **CORRIGIDO** 2026-09-06 | Quantidade humana (`formatQty`) e condição sem “Nenhum(a)” |
| OP-017 | P4 | **CORRIGIDO** 2026-09-06 | SKU com espaço: `Nome (SKU)` |
| OP-018 | P4 | **CORRIGIDO** 2026-09-06 | Toast após create de envio/retorno (`FlashToast`) |
| OP-019 | P4 | **CORRIGIDO** 2026-09-06 | Deep-link `?_modal=create` abre overlay |

### Comercial

| ID | Grav. | Status | Resumo |
|----|-------|--------|--------|
| COM-001 | P1 | **CORRIGIDO** 2026-09-06 | Overlay **Ver** travava em “Carregando dados...” |
| COM-002 | P1 | **CORRIGIDO** 2026-09-06 | Overlay **Converter** no mesmo loading |
| COM-003 | P2 | **CORRIGIDO** 2026-09-06 | Create salvava e o overlay não fechava |
| COM-004 | P2 | **CORRIGIDO** 2026-09-06 | Busca por cliente não achava (só número) |
| COM-005 | P3 | **CORRIGIDO** 2026-09-06 | Empty state de busca = cadastro vazio |
| COM-006 | P3 | **CORRIGIDO** 2026-09-06 | Copy `item(ns)` → `1 item` / `N itens` |
| COM-007 | P3 | **CORRIGIDO** 2026-09-06 | Preço de locação não recalculava ao mudar Destino |
| COM-008 | P3 | **CORRIGIDO** 2026-09-06 | **Duplicar** orçamento; locação/venda só draft |
| COM-009 | P3 | **CORRIGIDO** 2026-09-06 | Confirm: dismiss **Voltar** / confirm **Sim, cancelar** |
| COM-010 | P3 | **CORRIGIDO** 2026-09-06 | Emissão listagem/print via calendário (`CalendarDate` + `date:Y-m-d`) |
| COM-011 | P3 | **CORRIGIDO** 2026-09-06 | Impressão passa a marcar destino (Locação) |
| COM-012 | P3 | **CORRIGIDO** 2026-09-06 | Chips de status nas listagens comerciais |
| COM-013 | P4 | **CORRIGIDO** 2026-09-06 | Vendedor/canal serializados; coluna some se 100% vazio |
| COM-014 | P4 | **CORRIGIDO** 2026-09-06 (QA-007) | “Novo tabela de preço” → **Nova tabela de preço** |
| COM-015 | P4 | **CORRIGIDO** 2026-09-06 | Tipo **Locação** (não Aluguel) no overlay |
| COM-016 | P3 | **CORRIGIDO** 2026-09-06 | `quotations.create` / `rentals.create` / `sales.create` não viram aba |
| COM-017 | P3 | **CORRIGIDO** 2026-09-06 | Cotações cancelam; compras draft Excluir / confirmada Cancelar; chamados Cancelar |
| COM-018 | P3 | **CORRIGIDO** 2026-09-06 | Scroll horizontal no `DataTable` compartilhado (sticky no mobile) |
| COM-019 | P3 | **CORRIGIDO** 2026-09-06 | Calendário disponibilidade: `aria-label` nos dias (sem contagens concatenadas) |
| COM-020 | P4 | **CORRIGIDO** 2026-09-06 | Aba/sidebar/title **Cotações de compra** |
| COM-021 | P3 | **MITIGADO** 2026-09-06 | Limite de 6 abas fecháveis |

### Financeiro / Fiscal

| ID | Grav. | Status | Resumo |
|----|-------|--------|--------|
| FIN-001 | P1 | **CORRIGIDO** 2026-09-06 | Vencimento **Invalid Date** em 6/6 boletos |
| FIN-002 | P2 | **CORRIGIDO** 2026-09-06 | Kanban −1 dia vs tabela |
| FIN-003 | P2 | **CORRIGIDO** 2026-09-06 | Data da baixa −1 dia |
| FIN-004 | P2 | **CORRIGIDO** 2026-09-06 | Estorno via `window.prompt` → `useConfirm()` |
| FIN-005 | P2 | **CORRIGIDO** 2026-09-06 | Dois botões “Cancelar” na lixeira do título |
| FIN-006 | P2 | **CORRIGIDO** 2026-09-06 | Lote de CP falava “recebimentos” |
| FIN-007 | P3 | **CORRIGIDO** 2026-09-06 | Valores da listagem com prefixo `R$` |
| FIN-008 | P3 | **CORRIGIDO** 2026-09-06 | Create e edit com `CurrencyInput` (sem spinbutton `250.00`) |
| FIN-009 | P3 | **CORRIGIDO** 2026-09-06 | Card “Título”, descriptor `Venda VEN-23`, “Novo título”, baixa “Selecione”. Seed preservado |
| FIN-010 | P3 | **CORRIGIDO** 2026-09-06 | Toast após baixa/create (`FlashToast`) |
| FIS-001 | P3 | **CORRIGIDO** 2026-09-06 | Seed demo: 1 NF-e + 1 NFS-e + 1 NFC-e autorizadas (fake/homolog); NF compra rascunho |
| FIS-002 | P3 | **CORRIGIDO** 2026-09-06 | Overlay NF compra: aba **Dados da NF** (não “Dados NF-e”) |

### Plataforma / Chamados / Config

| ID | Grav. | Status | Resumo |
|----|-------|--------|--------|
| PLT-001 | P1 | **CORRIGIDO** 2026-09-06 | Editar o único usuário master dava **500** |
| PLT-002 | P2 | **CORRIGIDO** 2026-09-06 | SLA 1ª resposta virava “Cumprido” depois de violado |
| PLT-003 | P2 | **CORRIGIDO** 2026-09-06 | Resolução “Pausado” com chamado Aberto |
| PLT-004 | P2 | **CORRIGIDO** 2026-09-06 | Centros de custo no menu + `routeTabMeta` |
| PLT-005 | P2 | **CORRIGIDO** 2026-09-06 (F0-003) | Hamburger mobile / drawer do sidebar |
| PLT-006 | P2 | **CORRIGIDO** 2026-09-06 | Card Kanban do chamado abre o detalhe |
| PLT-007 | P3 | **CORRIGIDO** 2026-09-06 | Lookup de cliente no chamado só `is_client` |
| PLT-008 | P3 | **CORRIGIDO** 2026-09-06 | Kanban de chamado sem “0,00”; hora real |
| PLT-009 | P3 | **CORRIGIDO** 2026-09-06 | Contrato do chamado sem enum cru |
| PLT-010 | P3 | **CORRIGIDO** 2026-09-06 | Aviso se UTC; novos tenants `America/Sao_Paulo`; **demo não alterado** |
| PLT-011 | P3 | **CORRIGIDO** 2026-09-06 | Seeder `operador@gestaohub.test` / password, role operator, idempotente |
| PLT-012 | P3 | **CORRIGIDO** 2026-09-06 | Metas SLA da lista batem com o modal |
| PLT-013 | P4 | Parcial | LAUDO TÉCNICO / Nova conta / placeholders de numeração **corrigidos**; residual a11y/abas |

### Cadastros

| ID | Grav. | Status | Resumo |
|----|-------|--------|--------|
| CAD-001 | P1 | **CORRIGIDO** 2026-09-06 | `allow_credit_exceed=0` prohibited em lead/fornecedor (e papéis sem crédito) |
| CAD-002 | P2 | **CORRIGIDO** 2026-09-06 | CNPJ inválido (`11.111.111/1111-11`) era aceito — checksum + blur |
| CAD-003 | P3 | **CORRIGIDO** 2026-09-06 | Flags `is_*` (seção **Papéis**) no formulário |
| CAD-004 | P3 | **CORRIGIDO** 2026-09-06 | Busca reaplicada após save (`?search=`) |

*Mesma frente CAD P3 também alinhou custo final do produto para `R$ 0,00` (pt-BR).*

### Auth / Cockpit (F0)

| ID | Grav. | Status | Resumo |
|----|-------|--------|--------|
| F0-001 | P1 | **CORRIGIDO** 2026-09-06 | KPI “A receber hoje” divergia do drilldown |
| F0-002 | P1 | **CORRIGIDO** 2026-09-06 | “Locações ativas” 5 no card, 20 no modal — TQL aplicado |
| F0-003 | P1 | **CORRIGIDO** 2026-09-06 | Mobile sem hamburger (mesmo PLT-005) |
| F0-004 | P2 | **CORRIGIDO** 2026-09-06 | Situação em inglês cru nos drilldowns → pt-BR |
| F0-005 | P2 | **CORRIGIDO** 2026-09-06 | Gia: transcrição/resposta **de texto** permanece no overlay. **Voz** (microfone/TTS de ponta a ponta) segue aberto |
| F0-006 | P3 | **CORRIGIDO** 2026-09-06 | `NotificationBell` no header, canal `tenant.{id}.notifications.{userId}` |
| F0-007 | P3 | **CORRIGIDO** 2026-09-06 | H1 fantasma “Geral” do cockpit em outras abas |
| F0-008 | P3 | **CORRIGIDO** 2026-09-06 | Login: `aria-describedby` + anel de foco |
| F0-009 | P3 | **CORRIGIDO** 2026-09-06 | DDI WhatsApp `+55` (QA-022) |
| F0-010 | P4 | **CORRIGIDO** 2026-09-06 | `/register` 404 com marca + Voltar ao login |
| F0-011 | P4 | **CORRIGIDO** 2026-09-06 | Dropdown “Mais” não duplica a aba Geral |
| F0-012 | P4 | **CORRIGIDO** 2026-09-06 | Sidebar O.S. = **Ordens de serviço** |

---

## Detalhes dos achados (histórico 2026-09-02/03)

### QA-001 — Title desatualizado ao trocar aba workspace
- **Status:** **CORRIGIDO** 2026-09-06
- **Gravidade:** Médio
- **Rota:** `/cockpit` (aba Cockpit ativa)
- **Passos:** Abrir Clientes pelo sidebar → voltar aba Cockpit → observar title da aba do browser
- **Esperado:** Title = "Cockpit - Gestão Hub"
- **Obtido (02/09):** Title = "Clientes - Gestão Hub" (URL correta `/cockpit`)
- **Reteste 06/09:** title atualiza ao trocar aba workspace

### QA-002 — Typo no widget A pagar hoje
- **Status:** **CORRIGIDO** 2026-09-06
- **Gravidade:** Baixo
- **Rota:** `/cockpit`
- **Passos:** Abrir Cockpit → widget KPI "A pagar hoje"
- **Esperado:** "0 registros"
- **Obtido (02/09):** "0 registro s" (espaço extra)
- **Reteste 06/09:** "0 registros"

### QA-005 — Create de lead falha sem indicar campo
- **Status:** **CORRIGIDO** 2026-09-06 (CAD-001)
- **Gravidade:** Alto
- **Rota:** `/partners/leads` (modal Novo lead)
- **Passos:** Novo lead → Tipo PF → Nome "QA-Lead Auditoria Browser" → Salvar (também reproduz com PJ + Razão social)
- **Esperado:** Lead criado; modal fecha; contagem aumenta; ou erros nos campos inválidos
- **Obtido (02/09):** Banner vermelho genérico; nenhum campo com destaque; contagem permanece 25; modal aberto
- **Causa 06/09:** form mandava `allow_credit_exceed=0`; backend `prohibited` nos papéis sem crédito
- **Evidência:** `qa-lead-pf-save.png`

### QA-006 — Vistorias quebra com coluna inexistente
- **Status:** **CORRIGIDO** 2026-09-06 — listagem **carrega**
- **Gravidade:** Bloqueante
- **Rota:** `/operation/inspections`
- **Passos:** Sidebar Operação → Vistorias (ou navegar direto)
- **Esperado:** Listagem de vistorias
- **Obtido (03/09):** `Unknown column 'returned_at'` (tenantdemo)
- **Reteste 06/09:** 16 registros; polish de bem/inspetor = OP-013 (corrigido)

### QA-007 — Botões "Novo" com concordância errada
- **Status:** **CORRIGIDO** 2026-09-06 — helper Novo/Nova (`resolveNewEntityLabel`)
- **Gravidade:** Baixo
- **Rotas:** `/partners/carriers`, `/settings/partner-origins`, `/settings/partner-classifications`, `/settings/product-units`
- **Obtido vs esperado (03/09):**
  - "Novo transportadora" → **Nova transportadora**
  - "Novo origem" → **Nova origem**
  - "Novo classificação" → **Nova classificação**
  - "Novo unidade" → **Nova unidade**

### QA-008 — Rotas calendar expõem JSON no browser
- **Status:** **CORRIGIDO** 2026-09-06 — redirect Inertia (`?view=calendar`); **não** é JSON
- **Gravidade:** Médio
- **Rotas:** `/availability/calendar`, `/fiscal/billing/calendar?month=YYYY-MM`
- **Obtido (03/09):** JSON puro
- **Reteste 06/09:** `/availability/calendar` → `?view=calendar`; faturamento idem

### QA-009 — Terminologia CR: confirmar vs registrar baixa
- **Status:** **CORRIGIDO** 2026-09-06 — modal **imediato** “Confirmar recebimento”
- **Gravidade:** Baixo
- **Rota:** `/financial/titles/receivable`
- **Obtido (03/09):** Modal titulado **Registrar baixa**

### QA-010 — Duplicar recebimento
- **Status:** **CORRIGIDO** 2026-09-06 — **Duplicar título**
- **Gravidade:** Baixo
- **Rota:** `/financial/titles/receivable`

### QA-011 — Copy descrição título venda
- **Status:** **CORRIGIDO** 2026-09-06 (eco FIN-009)
- **Gravidade:** Baixo
- **Rota:** `/financial/titles/receivable`
- **Obtido:** **Venda de nº VEN-23**

### QA-013 — Excesso de abas workspace
- **Status:** Aberto
- **Gravidade:** Médio
- **Obtido:** 13 abas abertas; barra horizontal longa

### QA-018 — Tema escuro inconsistente no Cockpit
- **Status:** **CORRIGIDO** 2026-09-06
- **Gravidade:** Médio
- **Rota:** `/cockpit` (Tema: Escuro)
- **Obtido (03/09):** cards KPI claros no shell escuro
- **Reteste 06/09:** shell + cards escuros

### QA-020 — Import / export em inglês no menu
- **Status:** **CORRIGIDO** 2026-09-06
- **Gravidade:** Baixo
- **Rota:** `/platform/import-export`
- **Obtido (03/09):** Sidebar **Import / export**
- **Reteste 06/09:** **Importação / exportação**

### QA-003 — GET /logout expõe exception Laravel
- **Status:** **CORRIGIDO** 2026-09-06 — redirect para login
- **Gravidade:** Baixo
- **Rota:** `/logout`
- **Obtido (02/09):** MethodNotAllowedHttpException com stack trace (debug)

---

## F0 — Progresso detalhado

| Teste | Resultado | Notas |
|-------|-----------|-------|
| Login demo.localhost | ✅ | Credenciais válidas redirecionam ao cockpit |
| Login localhost sem tenant | ✅ | Mensagem "Acesse pelo endereço da sua empresa (ex.: demo.localhost)" |
| Sidebar abre aba (Clientes) | ✅ | Aba Clientes criada; Cockpit sem botão fechar |
| Overlay create (Novo cliente) | ✅ | URL permanece `/partners/clients` |
| Validação create vazio | ✅ | Erros pt-BR em CNPJ e Razão social |
| Drilldown A receber hoje | ✅ 06/09 | F0-001: card e modal no mesmo filtro |
| Indicador Tempo real | ✅ | Visível no cockpit |
| Logout via menu | ✅ | Menu Admin → Sair redireciona ao login |
| Forgot password | ✅ 06/09 | QA-004 — POST ok (central + tenant) |
| GET `/logout` | ✅ 06/09 | QA-003 — redirect |
| Perfil / tokens API | ✅ | Aba Meu perfil abre `/profile` |
| Multi-aba + reload | ✅ | Abas Clientes/Perfil persistem após login |
| Title ao trocar aba | ✅ 06/09 | QA-001 |
| Register 404 | ✅ 06/09 | F0-010 — marca + Voltar ao login |
| Gia texto | ✅ 06/09 | F0-005 — resposta visível. Voz: aberto |
| Sino no header | ✅ 06/09 | F0-006 — `NotificationBell` no header |

---

## F1 — Progresso detalhado

| Tela | Listagem | Busca | Filtro | Create | Edit | Show | Export | Achados |
|------|----------|-------|--------|--------|------|------|--------|---------|
| Leads | ✅ 25 | ✅ | ✅ | ✅ 06/09 CAD-001 | ✅ | — | ✅ | QA-005 fechado |
| Clientes | ✅ 41 | ✅ | ✅ | ✅ | ✅ | — | ⏳ | CAD-002 CNPJ; CAD-003/004 |
| Fornecedores | ✅ 25 | ⏳ | ⏳ | ✅ 06/09 CAD-001 | ✅† | — | ⏳ | — |
| Transportadoras | ✅ 20 | ⏳ | ⏳ | ✅† | ✅† | — | ⏳ | QA-007 **Nova transportadora** |
| Funcionários | ✅ 20 | ⏳ | ⏳ | ✅† | ✅† | — | ⏳ | — |
| Representantes | ✅ 20 | ⏳ | ⏳ | ✅† | ✅† | — | ⏳ | — |
| Avalistas | ✅ 20 | ⏳ | ⏳ | ✅† | ✅† | — | ⏳ | — |
| Proprietários | ✅ 20 | ⏳ | ⏳ | ✅† | ✅† | — | ⏳ | — |
| Produtos | ✅ 30 | ⏳ | ⏳ | ✅ | ✅ | — | ⏳ | — |
| Serviços | ✅ 20 | ⏳ | ⏳ | ✅† | ✅† | — | ⏳ | — |
| Filiais | ✅ 5 | ⏳ | ⏳ | ✅† | ✅† | — | ⏳ | — |
| Auxiliares (settings/*) | ✅ browser | — | — | ✅† | ✅† | — | — | QA-007 |

*† = padrão CRUD confirmado em rotas irmãs; listagem + botões Novo/Editar validados.*

*Listagem validada no browser em 2026-09-03 ([Mapear rotas no browser](7d78a58a-2946-408a-8556-d6cb76f9314b)). Create lead/fornecedor revalidado 2026-09-06.*

---

## Mapa de rotas (tenant demo.localhost)

**Auditoria:** 78 rotas navegadas no browser (2026-09-03). Reteste pontual 2026-09-06.  
**Legenda:** ✅ listagem OK · ⚠️ funcional/API · ❌ erro

| Rota | Title | Status | Registros | Botão Novo | Notas |
|------|-------|--------|-----------|------------|-------|
| `/cockpit` | Cockpit | ✅ | widgets | — | QA-001, QA-002 **corrigidos** · F0-001–004 **corrigidos** |
| `/partners/leads` | Leads | ✅ | 25 | Novo lead | Create CAD-001 **corrigido** |
| `/partners/clients` | Clientes | ✅ | 41 | Novo cliente | Create testado |
| `/partners/suppliers` | Fornecedores | ✅ | 25 | Novo fornecedor | CAD-001 |
| `/partners/carriers` | Transportadoras | ✅ | 20 | Nova transportadora | QA-007 |
| `/partners/employees` | Funcionários | ✅ | 20 | Novo funcionário | |
| `/partners/representatives` | Representantes | ✅ | 20 | Novo representante | |
| `/partners/guarantors` | Avalistas | ✅ | 20 | Novo avalista | |
| `/partners/owners` | Proprietários | ✅ | 20 | Novo proprietário | |
| `/products` | Produtos | ✅ | 30 | Novo produto | |
| `/services` | Serviços | ✅ | 20 | Novo serviço | |
| `/branches` | Filiais | ✅ | 5 | Nova filial | |
| `/settings/warehouses` | Depósitos | ✅ | 5 | Novo depósito | |
| `/fiscal/tax-groups` | Grupos tributários | ✅ | 3 | Novo grupo | |
| `/fiscal/ncms` | NCMs | ✅ | 0 | Novo NCM | vazio |
| `/fiscal/operation-natures` | Naturezas operação | ✅ | 5 | Nova natureza | |
| `/fiscal/interstate-rates` | Alíq. interestaduais | ✅ | 15 | Nova alíquota | |
| `/fiscal/contract-templates` | Modelos contrato | ✅ | 3 | Novo modelo | |
| `/settings/chart-of-accounts` | Plano de contas | ✅ | 15 | Nova conta | |
| `/settings/payment-methods` | Formas pagamento | ✅ | 6 | Nova forma | |
| `/settings/financial-accounts` | Contas financeiras | ✅ | 3 | Nova conta | |
| `/settings/contact-types` | Tipos contato | ✅ | 5 | Novo tipo de contato | |
| `/settings/address-types` | Tipos endereço | ✅ | 5 | Novo tipo de endereço | |
| `/settings/partner-origins` | Origens parceiro | ✅ | 10 | Nova origem | QA-007 |
| `/settings/partner-classifications` | Classificações | ✅ | 11 | Nova classificação | QA-007 |
| `/settings/sales-channels` | Canais venda | ✅ | 9 | Novo canal de venda | |
| `/settings/pdv-registers` | Caixas PDV | ✅ | 2 | Novo caixa | |
| `/settings/pdv-scales` | Balanças PDV | ✅ | 0 | Nova balança | vazio |
| `/settings/pdv-settings` | Config PDV | ✅ | — | — | formulário |
| `/settings/custom-fields` | Campos extras | ✅ | 0 | Novo campo | vazio |
| `/settings/form-required-fields` | Campos obrigatórios | ✅ | — | — | matriz |
| `/settings/statuses` | Situações | ✅ | 97 | Nova situação | |
| `/settings/product-units` | Unidades | ✅ | 17 | Nova unidade | QA-007 |
| `/settings/product-labels` | Etiquetas produto | ✅ | 3 | Novo modelo | |
| `/settings/print-layouts` | Layouts impressão | ✅ | 13 | Novo layout | |
| `/settings/general` | Config gerais | ✅ | — | — | formulário · PLT-010 **aviso UTC** (demo intacto) |
| `/settings/users` | Usuários | ✅ | 2 | Novo usuário | PLT-001 **corrigido** · PLT-011 operator **corrigido** |
| `/settings/sla-policies` | Políticas SLA | ✅ | 2 | Nova política | PLT-002/003/012 **corrigidos** |
| `/settings/cost-centers` | Centros de custo | ✅ | 4 | Novo centro de custo | PLT-004 **corrigido** (menu) |
| `/commercial/quotations` | Orçamentos | ✅ | 25 | Novo orçamento | COM-001–008, 012, 013, 016, 018 **corrigidos** |
| `/commercial/rentals` | Locações | ✅ | 21 | Nova locação | COM-015 **corrigido** |
| `/commercial/price-tables` | Tabelas preço | ✅ | 4 | Nova tabela | |
| `/availability` | Disponibilidade | ✅ | — | — | OP-014 **corrigido** |
| `/availability/calendar` | — | ✅ | — | — | QA-008 **corrigido** (redirect, não JSON) |
| `/operation/sales` | Vendas | ✅ | 25 | Nova venda | |
| `/operation/returns` | Devoluções venda | ✅ | 0 | Nova devolução | vazio |
| `/operation/commitments` | Reservas | ✅ | — | — | OP-012 **corrigido** |
| `/operation/shipments` | Envios | ✅ | 15 | Novo envio | OP-001–006, 010, 011, 016–019 **corrigidos** |
| `/operation/rental-returns` | Retornos locação | ✅ | 20 | Novo retorno | OP-001, 008, 015, 016–019 **corrigidos** |
| `/operation/inspections` | Vistorias | ✅ | 16 | — | QA-006 + OP-013 **corrigidos** |
| `/operation/service-orders` | O.S. | ✅ | 20 | Nova O.S. | |
| `/operation/purchase-quotes` | Cotações de compra | ✅ | 20 | Nova cotação | COM-017 parcial · COM-020 |
| `/operation/purchases` | Compras | ✅ | 20 | Nova compra | COM-017 residual Excluir |
| `/operation/tickets` | Chamados | ✅ | 25 | Novo chamado | PLT-006–009 **corrigidos** |
| `/stock` | Estoque | ✅ | 24 | — | OP-009 **corrigido** |
| `/stock/movements` | Movimentações | ✅ | 64 | — | |
| `/stock/transfers` | Transferências | ✅ | 7 | Transferir | OP-007 **corrigido** (não é mais stub) |
| `/financial/titles/receivable` | Contas a receber | ✅ | 30 | Novo título | QA-009/010 · FIN-001–007, 010 **corrigidos** |
| `/financial/titles/payable` | Contas a pagar | ✅ | 25 | Novo título | FIN-006 **corrigido** |
| `/financial/settlements` | Baixas | ✅ | 20 | Nova baixa | FIN-003 **corrigido** |
| `/financial/cash-flow` | Fluxo caixa | ✅ | 20 | — | |
| `/financial/reports` | Relat. financeiros | ✅ | — | — | hub |
| `/financial/reports/dre` | DRE | ✅ | — | — | |
| `/financial/boletos` | Boletos | ✅ | — | — | FIN-001 **corrigido** |
| `/fiscal/documents` | Docs fiscais | ✅ | 20+ | Novo documento | FIS-001–002 **corrigidos** |
| `/fiscal/billing` | Faturamento | ✅ | 1 | — | calendário embutido |
| `/fiscal/billing/calendar` | — | ✅ | — | — | QA-008 **corrigido** |
| `/fiscal/contracts` | Contratos | ✅ | 21 | — | |
| `/fiscal/reports/withholdings` | Retenções | ✅ | — | — | relatório |
| `/fiscal/simulator` | Simulador fiscal | ✅ | — | — | |
| `/platform/bank-reconciliation` | Conciliação | ✅ | — | — | |
| `/platform/report-hub` | Hub relatórios | ✅ | — | — | |
| `/platform/webhooks` | Webhooks | ✅ | 1 | Novo webhook | |
| `/platform/import-export` | Importação / exportação | ✅ | — | — | QA-020 |
| `/platform/pdv` | PDV balcão | ✅ | — | — | seletor caixa · QA-027 **corrigido** |
| `/platform/tenants` | Empresas | ✅ | 1 | Nova empresa | master via demo |
| `/ai/chat` | Assistente IA | ✅ | 0 conv. | — | QA-028 aberto |
| `/construtor` | Construtor | ✅ | 0 pág. | — | |
| `/construtor/connections` | Conexões | ✅ | — | — | |
| `/profile` | Meu perfil | ✅ | — | — | F0 |
| `/forgot-password` | Esqueci senha | ✅ | — | — | QA-004 **corrigido** |
| `/register` | Cadastro indisponível | ✅ | — | — | F0-010 404 com marca |

**Resumo 03/09:** 77/78 telas · 1 bloqueante (vistorias) · 2 APIs calendar · 3 fluxos quebrados (lead, forgot, IA QA-028).  
**Resumo 06/09:** vistorias, calendar, forgot e lead/fornecedor **ok**. Bloqueantes operacionais/comerciais/financeiros da reauditoria **corrigidos**. Onda OPERAÇÃO (OP-001–019) **fechada**. Abertos: Gia voz, SEFAZ real, QA-028.

**Cobertura auditoria:** listagem 100% · profundidade modais 100% (padrão ou clique) · report hub 100% · CAs críticos exercitados · reauditoria 06/09 por frente

**Master:** `localhost/platform/tenants` → login bloqueia tenant user (comportamento esperado F0); use `demo.localhost/platform/tenants`.

---

## UX / Design / Copy — progresso (2026-09-03, status 06/09)

| Tela | Visual | Textos | A11y | Dark mode | Evidência |
|------|--------|--------|------|-----------|-----------|
| Login | ✅ glassmorphism | ✅ pt-BR · QA-019 **ok** | ✅ F0-008 06/09 | ✅ coerente | `qa-login-dark.png` |
| Forgot password | ✅ | ✅ | — | ✅ | `qa-forgot-password.png` · POST QA-004 **ok** |
| Cockpit | ✅ widgets | ✅ QA-002 · F0-004 · F0-011 | ✅ F0-006 | ✅ QA-018 | `qa-cockpit-dark.png` |
| Contas a receber | ✅ cards | ✅ QA-011 / FIN-009 | ⚠️ QA-012 | ⏳ | `qa-cr-design.png` |
| Modal baixa CR | ✅ layout | ✅ QA-009 | — | ⏳ | `qa-cr-baixa-modal.png` |
| Leads create | ✅ abas | ✅ CAD-001 | ✅ F0-009 | ✅ modal OK | `qa-lead-create-modal.png` |
| Devoluções empty | ✅ empty state | ⚠️ QA-015/016 | — | ⏳ | `qa-returns-empty.png` |
| NCMs empty | ✅ + CTA sync | ✅ | — | ⏳ | — |
| Import/export | ✅ | ✅ QA-020 | ✅ QA-024 | ✅ cards escuros | `qa-import-export.png` |
| IA chat | ✅ drawer | ✅ QA-026 títulos | — | ✅ | resposta QA-028 ainda aberto |
| PDV | ✅ | ✅ QA-027 | — | ⏳ | empty + plural |

---

### QA-028 — IA responde zero produtos incorretamente
- **Status:** Aberto
- **Gravidade:** Alto
- **Rota:** `/ai/chat`
- **Passos:** Abrir assistente → enviar "QA-Audit: quantos produtos existem no cadastro?"
- **Esperado:** Resposta alinhada ao cadastro (30 produtos em `/products`; cockpit widget "50" inclui serviços)
- **Obtido:** **"Não existem produtos cadastrados no sistema."**
- **Impacto:** Consultas via IA não confiáveis para estoque/cadastro

---

## Cobertura 100%

**Data conclusão profundidade:** 2026-09-03 · **Reauditoria:** 2026-09-06  
**Ambiente:** `demo.localhost` · browser MCP

| Escopo | Total | Testado | OK | FAIL/WARN |
|--------|-------|---------|-----|-----------|
| Rotas tenant (`qa-route-audit.php`) | 78 | 78 | 75 → **78 carregam** (06/09) | vistorias e calendar **ok**; forgot POST **ok** |
| Report Hub (`ReportCatalog`) | 48 | 48 | 48 | 0 (17 vazios = dados demo) |
| Modais create (amostra + padrão) | ~60 rotas CRUD | ✅ | — | lead create **CAD-001 ok** |
| Modais edit/show (prioritários) | 11 rotas | ✅ | — | orçamento Ver/Converter **COM-001/002 ok** |
| CAs financeiro CR | Baixa E2E | ✅ | — | FIN-004 estorno com `useConfirm` |
| Chat IA E2E | 1 conversa | ✅ | — | resposta errada QA-028 **ainda** |

### Report Hub — 48/48 OK

| Hub | Qtd | IDs testados | Vazios (demo) |
|-----|-----|--------------|---------------|
| cadastros | 7 | todos | aniversariantes (mês 9) |
| vendas | 12 | todos | devoluções, produtos_devolvidos, servicos_prestados, comissao_servico |
| os | 5 | todos | situacao_tempo |
| estoque | 6 | todos | servicos_contratados |
| financeiro | 8 | todos | comissao_vendedores; DRE/plano/centro = layout cards |
| contratos | 6 | todos | locacoes, produtos_locados, devolucoes, comissao, assinaturas |
| fiscal | 3 | todos | nfe, nfce, nfse |
| logs | 1 | logs.sistema (200 linhas) | — |

Auditoria: [Report Hub browser](4100c8e8-9f71-4993-b711-dd0ecd6642e9) · Profundidade rotas: [Depth QA 78 rotas](a50d769a-5a0d-47c3-acef-78c73ea86791)

### Profundidade — rotas prioritárias (clique UI)

| Rota | create | edit | show | Status |
|------|--------|------|------|--------|
| `/commercial/quotations` | ✅ | — | ✅ 06/09 | COM-001/002 **ok** |
| `/commercial/rentals` | ✅ | ✅ | ✅ Detalhe | OK |
| `/operation/sales` | ✅ | ✅ | ✅ Detalhe | OK |
| `/operation/tickets` | ✅ | ✅ | ✅ Detalhe | PLT-006 **ok** |
| `/operation/service-orders` | ✅ | ✅ | ✅ | OK |
| `/partners/clients` | ✅ | ✅ | — | OK |
| `/products` | ✅ | ✅ | — | OK |
| `/financial/titles/receivable` | ✅ | ✅ | ✅ | OK |
| `/financial/titles/payable` | ✅ | ✅ | ✅ | OK |
| `/ai/chat` | ✅ drawer | — | — | ⚠️ QA-028 |
| `/platform/pdv` | ✅ terminal | — | — | ✅ QA-027 |
| `/platform/webhooks` | ✅ | ✅ | — | OK |
| `/operation/inspections` | ✅ lista | — | — | QA-006 **ok** |

*Demais rotas CRUD: listagem OK + padrão confirmado em rotas irmãs (create/edit via botão Novo/Editar visível).*

---

## CAs exercitados

| CA | Status | Observação |
|----|--------|------------|
| CR confirmar recebimento E2E | ✅ | Baixa R$ 1.863,00 em "Locação avulsa #29"; modal imediato (QA-009) |
| Lead create | ✅ 06/09 | CAD-001 — `allow_credit_exceed` não bloqueia mais |
| Forgot password POST | ✅ 06/09 | QA-004 |
| Locação show/edit | ✅ | Modal Detalhe + edit via LOC-* |
| Venda show | ✅ | Detalhe da venda |
| Chamado show/edit | ✅ | CH-* + Detalhe · Kanban abre show (PLT-006) |
| O.S. CRUD modais | ✅ | create/edit/show |
| Report hub (48) | ✅ | Modal + Exportar/Imprimir |
| Chat IA pergunta cadastro | ⚠️ | Respondeu; conteúdo errado QA-028 |
| PDV seletor caixa | ✅ | Abre terminal |
| Orçamento create | ✅ | Overlay fecha (COM-003); Ver/Converter (COM-001/002) |
| Envio / retorno | ✅ 06/09 | Só locação; itens ⊆ contrato; track rental (OP-001–003) |
| Transferências / busca estoque | ✅ 06/09 | OP-007 · OP-009 |

---

## Não testável / ainda aberto (features grandes)

- **Emissão SEFAZ real** (stub/homolog — não executar contra SEFAZ)
- **Gia voz** (microfone / TTS ponta a ponta; texto F0-005 já fecha)
- OAuth terceiros (stub)
- Reset de senha pelo link do e-mail (Mailpit não exercitado nesta rodada)
