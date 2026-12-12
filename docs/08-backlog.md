# Backlog

Épicos e dependências organizados por onda de entrega. Cada onda exige aprovação antes da seguinte.

---

## Onda 0 — Bootstrap

**Objetivo:** fundação técnica e UX base.

| Épico | Itens | RF relacionados |
|-------|-------|-----------------|
| Infra | Laravel + Breeze Inertia React, tenancy subdomain, CI | RF-MT-02 |
| Shell UX | AppShell, WorkspaceTabBar, sidebar, sessionStorage | RF-UX-09 |
| Filtros TQL | FilterBuilder backend + React, demo em parceiros | RF-UX-10, RF-ERP-24, RF-GC-29 |
| Cockpit inicial | Widgets placeholder financeiros | RF-ERP-19 parcial |
| Parceiros demo | Listagem + filtros TQL | — |
| Documentação | docs/01–13 | — |

**Dependências:** nenhuma (greenfield).

---

## Onda 1 — Fundação

**Objetivo:** tenant, cadastros, fiscal, estoque base.

| Épico | Itens | RF relacionados |
|-------|-------|-----------------|
| Tenant | Onboarding, usuários, perfis, filiais | RF-MT-01, RF-MT-03, RF-MT-04 |
| Parceiros | CRUD completo, papéis, EAV, duplicidade | RF-PAR-*, RF-ERP-26, RF-GC-01 |
| Produtos | 8 abas produto, 4 abas serviço, modos controle | RF-PRD-*, RF-ERP-27, RF-GC-02 |
| Fiscal | Tributações 6 abas, naturezas, atividades, simulador | RF-ERP-25, RF-FAT-05, RF-GC-17, 18 |
| Estoque | Saldos, movimentações, ajustes, transferências | RF-ERP-05 parcial, RF-GC-10 |
| Customização | Campos extras + situações configuráveis | RF-ERP-23, RF-CF-*, RF-GC-26, 27 |
| UX listagens | DataTable + TQL em cadastros; modo Kanban visual nas listagens com situação | RF-ERP-24, RF-GC-29 |
| Bens seriados | Assets, medidores, state machine | RF-PRD-02 |
| Transversal | Auditoria, anexos, comentários, timeline | RF-AUD-*, RF-UX-04 |

**Dependências:** Onda 0.

---

## Onda 2 — Comercial locação

**Objetivo:** disponibilidade, formulário enxuto de locação, paridade comercial baseline.

| Épico | Itens | RF relacionados |
|-------|-------|-----------------|
| Preços | Tabelas, valores venda, grades, BOM | RF-PRC-*, RF-ERP-07–09, RF-GC-03–05 |
| **Locação (UX atual)** | `RentalQuickForm` + painel da locação + ciclo físico envio/retorno | RF-COM-*, RF-OPE-* |
| Orçamentos | Produto/serviço completos | RF-ERP-01, RF-GC-06 |
| Locação GC | Recorrência, fatura, entrega/retirada | RF-ERP-10 parcial, RF-GC-21 |
| Locação avançada | Wizard 22 etapas, negociação→contrato | RF-COM-*, RF-REC-* |
| Disponibilidade | Consulta, calendário, reserva/alocação | RF-DSP-* |
| Cockpit | Widgets financeiros básicos | RF-ERP-19 início, RF-GC-30 |

**Dependências:** Onda 1 (produtos, parceiros, fiscal).

**CAs prioritários:** CA-04, CA-17, CA-18, CA-19, CA-20, CA-21, CA-24.

---

## Onda 3 — Operação física

**Objetivo:** separação, envio, retorno, paridade vendas/OS/compras.

| Épico | Itens | RF relacionados |
|-------|-------|-----------------|
| Operação | Separação, envio, retorno, vistoria, substituição, manutenção | RF-OPE-* |
| Vendas | Pedidos, canal, frete, devoluções | RF-ERP-02, 03, RF-GC-07, 08 |
| O.S. | Equipamento + painel widgets | RF-ERP-04, RF-GC-09 |
| Chamados | Central de atendimentos + SLA hora útil + conversão O.S. | RF-TKT-01..09 |
| Compras | Pedidos + cotações | RF-ERP-06, RF-GC-11 |
| Estoque | Import planilha/NF, etiquetas | RF-ERP-05 completo, RF-GC-10 |
| Devolução locação | Retirada operacional | RF-ERP-12 parcial, RF-GC-23 |
| Renovação | Termo aditivo, novos ciclos | RF-REC-04 |

**Dependências:** Onda 2 (locação ativa, disponibilidade).

**CAs prioritários:** CA-02, CA-03, CA-05, CA-08, CA-12–16, CA-22, CA-23, CA-25, CA-TKT-01..09.

---

## Onda 4 — Documentos e fiscal

**Objetivo:** contratos, assinatura, faturamento, emissão fiscal stub.

| Épico | Itens | RF relacionados |
|-------|-------|-----------------|
| Documentos | Word/PDF, placeholders, condicionais | RF-DOC-* |
| Assinatura | Clicksign stub, e-assinaturas lote | RF-COM-07, RF-ERP-22, RF-GC-24, 28 |
| Faturamento | Por ciclo, antecipado, proporcional | RF-FAT-* |
| Fiscal stub | NF-e/NFS-e/NFC-e/NF compras, import XML | RF-ERP-13, 14, RF-GC-19, 20 |
| Contratos serviço | Assinaturas recorrentes | RF-ERP-11, RF-GC-22 |
| Locação GC | Faturamento completo | RF-ERP-10 completo, RF-GC-21 |

**Dependências:** Onda 2–3 (locação, ciclos).

**CAs prioritários:** CA-01.

---

## Onda 5 — Financeiro

**Objetivo:** títulos, baixas, fluxo, relatórios iniciais.

| Épico | Itens | RF relacionados |
|-------|-------|-----------------|
| Títulos | CR/CP unificado, parcelas, contas fixas | RF-FIN-*, RF-ERP-15, RF-GC-12–14 |
| Baixas | Parcial, total, estorno | RF-FIN-02, 03 |
| Auxiliares | Plano contas, centros, rateio, DRE, fluxo 5 visões | RF-FIN-06 |
| Boletos | Stub remessa/retorno | RF-ERP-16, RF-GC-15 |
| Comissionamento | Regras + metas | RF-ERP-21, RF-GC-32 |
| Relatórios | Hubs cadastros, financeiro, contratos | RF-ERP-18 início, RF-GC-25 |
| Cockpit | Gráficos completos | RF-ERP-19 completo, RF-GC-30 |

**Dependências:** Onda 4 (faturamento).

**CAs prioritários:** CA-06, CA-07, CA-11.

---

## Onda 6 — Plataforma

**Objetivo:** API, integrações, PDV, conciliação, relatórios restantes.

| Épico | Itens | RF relacionados |
|-------|-------|-----------------|
| API | OAuth 2.0, REST v1, webhooks | RF-PLT-* |
| Import/export | CSV, planilhas | RF-PLT-04 |
| Relatórios | Hubs vendas, O.S., estoque, fiscal, logs | RF-ERP-18 completo, RF-GC-25 |
| Conciliação | Import extrato + match manual stub | RF-ERP-17, RF-GC-16 |
| PDV | Balcão simplificado + caixa + balanças stub | RF-ERP-20, RF-GC-31 |
| Hooks | Marketplace, bancos (interfaces) | — |

**Dependências:** Onda 5.

**CAs prioritários:** CA-09.

---

## Onda 7 — Agentes IA

**Objetivo:** chat operacional com mesmas regras e permissões.

| Épico | Itens | RF relacionados |
|-------|-------|-----------------|
| Chat IA | Action registry, confirmações críticas | RF-IA-* |
| Construtor | Telas por IA, catálogo, runtime, publicação | RF-ELO-* |
| Cadastro assistido | Parceiro, produto, serviço, atividade de serviço, unidade, etiqueta, tabela de preço, filial, depósito, cadastros financeiros e **Auxiliares** (11 telas) via IA | RF-IA-01 |
| Testes | Cenário CA-10 | CA-10 |

**Dependências:** Ondas 1–6 (services estáveis).

---

## Épico Field — paridade Auvo (pós-F9)

**Objetivo:** fechar gaps comerciais vs [Auvo Service](https://www.auvo.com/) sem abandonar o diferencial locação + ERP. **ICP:** locação + field integrado ([decisão](10-premissas-e-decisoes-pendentes.md#decisão-icp-benchmark-auvo)). Matriz completa: [20 — Benchmark Auvo](20-benchmark-auvo.md).

**Dependências:** Field F0–F9 entregue ([19 — Rastreabilidade](19-field-rastreabilidade.md)); módulos `field.modules.*` conforme feature.

### H1 — Paridade Auvo Service (P0)

| ID | Item | Entregáveis | Depende de |
|----|------|-------------|------------|
| FLDAUVO-H1-01 | Pesquisa de satisfação pós-visita | **Parcial→OK (2026-10):** `field.settings.satisfaction`, rating público, `FieldVisitPostCompletionService` | Conclusão visita, e-mail parceiro |
| FLDAUVO-H1-02 | Relatório km rodado | **Parcial→OK (2026-10):** `field_visits.traveled_km`, `campo.km_rodado`; falta valor/km reembolso | Módulo `vehicles` ou GPS ativo |
| FLDAUVO-H1-03 | Orçamento leve no app técnico | **Parcial (2026-10):** API + `QuotationsScreen` + e-mail send; falta UX rica Auvo | Permissões comercial |
| FLDAUVO-H1-04 | Entrega relatório visita ao cliente | **Parcial (2026-10):** e-mail pós-conclusão + link tracking; PDF template opcional pendente | `field.modules.templates` |
| FLDAUVO-H1-05 | Baixa peça na visita (mochila) | **OK (FC):** consumo mochila + order-lines — ver [24](24-auvo-mobile-paridade.md) | `field.modules.stock` |

**Ordem sugerida:** H1-05 → H1-04 → H1-01 → H1-02 → H1-03 (estoque e entrega desbloqueiam satisfação e km com dados consistentes).

### H2 — Portal cliente (P1)

| ID | Item | Entregáveis |
|----|------|-------------|
| FLDAUVO-H2-01 | Área do cliente enriquecida | Branding tenant; solicitar serviço (existente); **consultar títulos** e 2ª via; anexos/relatórios de O.S. |
| FLDAUVO-H2-02 | Pedido de orçamento pelo portal | Form → chamado ou negociação; notificação interna |

### H3 — OPS-like (P2, sob demanda)

| ID | Item | Nota |
|----|------|------|
| FLDAUVO-H3-01 | Certificações com validade + bloqueio despacho | Só se ICP facilities |
| FLDAUVO-H3-02 | Turnos / escalas field | Distinto PDV turno |
| FLDAUVO-H3-03 | Terceiros executando visita (SRM field) | KPI comparável equipe própria |
| FLDAUVO-H3-04 | CMMS KPIs (MTTR, MTBF, custo/ativo) | Fora do core locação |
| FLDAUVO-H3-05 | IA despacho / copiloto técnico | Evoluir além de `QueryFieldVisitsTool` |

### Diferencial locação (paralelo H1, P0 product)

| ID | Item | Entregáveis |
|----|------|-------------|
| FLDAUVO-DIF-01 | Jornada chamado → locação ativa → O.S. → visita | UX e relatórios que mostrem vínculo RF-TKT-02 ponta a ponta |
| FLDAUVO-DIF-02 | O.S. pós-entrega locação (instalação/manutenção) | Templates de atividade + recorrência ligados a compromisso operacional |

---

## Épico paridade Field Control (F10–F15)

**Critério:** paridade **funcional** (o usuário consegue fazer as mesmas tarefas), não equivalência de código/fonte FC. Recovery FC = inventário de capacidades; implementação = modelo unificado GH + UX doc 17/18.

Matriz **FUNC-* OK** (paridade funcional baseline FC) em [23-paridade-fieldcontrol-implementacao.md](23-paridade-fieldcontrol-implementacao.md): pending-tasks, requisições estoque, part units/garantias/assinaturas, hub O.S., offline sync ampliado, painel mapa/gantt, histórico GPS mapa, policy cellphone completa, planos atividade (link recurrences). Evoluções futuras = refinamento UX/nativo (scanner dedicado), não bloqueio de paridade.

Integrações Omie/Conta Azul **fora de escopo**.

---

## Critérios de conclusão por onda

- RF/RN documentados para módulos entregues
- CAs da onda cobertos por testes Pest (+ E2E prioritários)
- Paridade RF-GC da onda validada ([13 — Matriz paridade](13-matriz-paridade-gestaoclick.md))
- Recorrência ≠ renovação; saldos operacionais distintos; disponibilidade não misturada na UI
