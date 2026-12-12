# Field Control × Gestão Hub — comparação funcional

Comparação **full-stack** por capacidade de negócio (painel Inertia, API `/api/v1/field/*`, apps `field-technician` / `field-manager`, portais `field.public.*`). Foco em **funcionalidade e divergência de detalhe**, não em tecnologia.

**Inventário Field Control:** [21-fieldcontrol-funcionalidades.md](21-fieldcontrol-funcionalidades.md) (`FC-DOM-###`).  
**Baseline LocERP Field:** [18-field-service.md](18-field-service.md), [19-field-rastreabilidade.md](19-field-rastreabilidade.md).  
**Data:** 2026-10-25.

### Legenda de situação

| Situação | Significado |
|----------|-------------|
| **Equivalente** | Mesmo objetivo; diferenças só de nomenclatura ou UX menor |
| **Parcial** | Objetivo alinhado; lacunas ou regras diferentes (ver Divergências) |
| **Ausente LocERP** | FC tem; Gestão Hub não entrega na superfície indicada |
| **Ausente FC** | Gestão Hub tem; FC recovery não evidencia equivalente |
| **Superior LocERP** | LocERP cobre mais ou integra ERP/locação além do FC |

---

## Tabela resumo (CMP)

| ID | Capacidade | Situação |
|----|------------|----------|
| CMP-001 | Autenticação app campo | Parcial |
| CMP-002 | Config remota app mobile | Parcial |
| CMP-003 | Clientes / CRM | Parcial |
| CMP-004 | Locais, setores, ambientes | Parcial |
| CMP-005 | Catálogo serviços/produtos | Superior LocERP |
| CMP-006 | OS / documento de serviço | Parcial |
| CMP-007 | Visita / task de campo | Parcial |
| CMP-008 | Chamados / tickets | Parcial |
| CMP-009 | Agenda e calendário despacho | Parcial |
| CMP-010 | Painel operacional do dia | Parcial |
| CMP-011 | Roteirização / otimização | Parcial |
| CMP-012 | Histórico rota GPS | Parcial |
| CMP-013 | Execução visita (transições) | Parcial |
| CMP-014 | Check-in / raio geográfico | Equivalente |
| CMP-015 | Formulários dinâmicos | Parcial |
| CMP-016 | Despesas / reembolsos | Parcial |
| CMP-017 | Pendências | Equivalente |
| CMP-018 | Orçamentos no mobile | Ausente LocERP |
| CMP-019 | Produtos/serviços na OS (mobile) | Ausente LocERP |
| CMP-020 | Equipamentos + QR | Parcial |
| CMP-021 | Peças / part units | Ausente LocERP |
| CMP-022 | Estoque mochila (mobile) | Parcial |
| CMP-023 | Veículos / frota | Parcial |
| CMP-024 | Recorrências / PMOC | Parcial |
| CMP-025 | Planos de atividade | Ausente LocERP |
| CMP-026 | SLA / prazos | Parcial |
| CMP-027 | Colaboradores / skills / ausências | Parcial |
| CMP-028 | Territórios | Parcial |
| CMP-029 | GPS contínuo / geofence | Parcial |
| CMP-030 | Link tracking / portal público | Parcial |
| CMP-031 | Área do cliente B2B | Parcial |
| CMP-032 | Offline / sync | Parcial |
| CMP-033 | Notificações push / in-app | Parcial |
| CMP-034 | Realtime despacho | Superior LocERP |
| CMP-035 | Relatórios Field | Parcial |
| CMP-036 | Templates PDF OS | Parcial |
| CMP-037 | Integrações Omie / Conta Azul | Ausente LocERP |
| CMP-038 | Auditoria global | Parcial |
| CMP-039 | IA copiloto / rewrite | Parcial |
| CMP-040 | Assinatura SaaS módulos Field | Parcial |
| CMP-041 | Avaliação pós-visita (rating link) | Ausente LocERP |
| CMP-042 | App gestor mobile | Parcial |
| CMP-043 | App técnico — cadastro OS/cliente | Parcial |
| CMP-044 | Licenças colaborador (billing) | Superior LocERP |
| CMP-045 | Locação + ERP integrado | Superior LocERP |

---

## Fichas detalhadas (núcleo operacional)

### CMP-007 / FC-DOM-007 — Visita (LocERP) × Task (FC)

**Field Control**

1. Entidade **task** com agendamento, status rico, rating, múltiplos colaboradores, veículo, geofence entry/exit.
2. Task sempre ligada a **order**; várias tasks por OS.
3. App: rotas `/task`, `/tasks`, `/pending-tasks`; ops `TasksQuery`, `TasksUpdateMutation`.
4. Regras: conflito overlap; config impede múltiplas tasks simultâneas por colaborador.

**Gestão Hub**

1. Entidade **`field_visits`** filha de **`commercial_documents`** (`service_order`).
2. Status: pending, scheduled, en_route, in_progress, paused, completed, impeded, cancelled (`FieldVisitTransitionCatalog` mobile vs painel).
3. App técnico: agenda por dia, transições, SLA no payload mobile.
4. Limite **20 visitas/OS**, **10** secundários (`FieldLimits`).

**Divergências**

1. FC separa **order** (dados comerciais/técnicos pesados) de **task** (execução); LocERP concentra execução na visita e OS no documento comercial.
2. FC: rating 1–5 e link de avaliação (`TasksSendRatingLinkMutation`); LocERP: sem fluxo equivalente no app.
3. FC: pending-tasks como rota dedicada + config `mobileShowPendingTasks*`; LocERP: pendências em `field_pendings` (menu app), não “tasks pendentes” no mesmo sentido.
4. FC: até 150 equipamentos por task no dialog; LocERP: `MAX_PRODUCT_LINES_PER_VISIT = 150` alinhado, mas UI mobile não expõe linhas de produto na visita.

**Situação:** Parcial

---

### CMP-013 / FC-DOM-006–007 — Execução na visita

**Field Control (mobile + OS)**

1. Finalizar OS (`/save-order`); materiais; warranties; part units; múltiplas assinaturas; labels; anexos vídeo/foto; formulários OS e task.
2. Watermark configurável em fotos.
3. Checklist implícito em formulários por serviço.

**Gestão Hub**

1. **Técnico** (`VisitDetailScreen`): transições com sheet impedimento/conclusão; checklist `completion_checklist` (assinatura opcional, forms obrigatórios, fotos opcionais); captura foto; assinatura canvas; forms via `FieldFormRenderer`; comentários API; share tracking/en-route/maps; pendência/despesa atalho.
2. **Backend:** `FieldVisitCompletionGuard` bloqueia conclusão se checklist falhar; check-in raio (`FieldMobileSettings.check_in_radius_meters`, default 300 m alinhado a `FieldLimits`).
3. **Gestor** (`VisitDetailScreen` manager): transições, reassign, reagendar, comentários, anexos, despesas com comprovante, checklist conclusão.

**Divergências**

1. FC: consumo de **materiais/peças** e **warranties** na OS; LocERP: mochila só **consulta saldo** (`BackpackScreen`), sem baixa na visita (backlog FLDAUVO-H1-05).
2. FC: editor de **vídeo**; LocERP: só imagem na visita.
3. FC: múltiplas assinaturas (`orders_signatures`); LocERP: `customer_signature` / `signed_at` único.
4. LocERP: checklist de conclusão **estruturado** no bootstrap (`enforce_completion_checklist`); FC: exigências via forms + config dispersa.

**Situação:** Parcial

---

### CMP-032 / FC-DOM-022 — Offline e sincronização

**Field Control**

1. SQLite **108 tabelas** espelhadas; leitura/escrita local para clientes, OS, tasks, estoque, etc.
2. Fila genérica `sync_requests` (HTTP serializado) + fila de arquivos separada.
3. Worker background com app fechado; retry e `offline_errors`.
4. Pull incremental de OS (`OrderSynchronizationsQuery`).

**Gestão Hub**

1. **Pull** (`GET /field/sync/pull`): apenas **`field_visits`** atualizadas (`since`, `mine`, limite **200**), cursor ISO.
2. **Push** (`POST /field/sync/push`): operações tipadas `transition`, `pending`, `expense`, `attachment` com `op_id` e **`FieldSyncOperationReceipt`** (idempotência).
3. App: fila AsyncStorage + `SyncQueueScreen`; modo offline manual; pull/push explícitos no menu.
4. Sem cache local relacional de clientes/OS/catálogo.

**Divergências**

1. FC opera **dias offline** com catálogo completo; LocERP opera offline **só para mutações enfileiradas** sobre visitas já conhecidas.
2. FC: qualquer endpoint enfileirável; LocERP: whitelist de 4 kinds no push.
3. LocERP: comprovante despesa base64 no push; FC: fila de upload dedicada para binários (padrão mais escalável para anexos grandes).

**Situação:** Parcial

---

### CMP-002 / FC-DOM-002 — Config remota do app

**Field Control** — dezenas de flags, muitas por **lista de employee id** (criar OS, listar/criar clientes, GPS obrigatório, pending tasks, navegação dias agenda, editar custom fields, card customizado, watermark, etc.).

**Gestão Hub** — `FieldMobileSettings` (5 chaves tenant): raio check-in, enforce checklist conclusão, allow reorder agenda, allow out-of-order start, allow photo gallery. Módulos em `FieldModuleRegistry` (routing, stock, equipments, sla, …) no bootstrap, não por colaborador.

**Divergências**

1. Granularidade **por técnico** (FC) vs **por tenant** (LocERP).
2. FC: regras de simultaneidade de tasks; LocERP: `allow_out_of_order_start` + ordem agenda (`FieldVisitAgendaOrderService`).
3. LocERP: gates de módulo contratável alinhados a produto ERP; FC: gates via assinatura erebor + marketplace.

**Situação:** Parcial

---

### CMP-011 / FC-DOM-008 — Roteirização

**Field Control**

1. VRP externo (saruman): multi-técnico, cotas, tier advanced, compra de créditos.
2. Dialog 3 passos no painel; histórico de rotas 40 dias.

**Gestão Hub**

1. **Web:** `FieldDispatchController::optimize`, mapa OSM, calendário reagendável (`FieldRoutingService`, módulo `routing` / `routing_advanced`).
2. **App técnico:** OSRM via `FieldDirectionsService` (`FIELD_OSRM_BASE_URL`); `suggest-optimize` / `apply-optimize`; mapa dia + `DayNavigationScreen` nativo/web.
3. Cotas: `SIMPLE_ROUTING_MONTHLY_QUOTA` 500; advanced 50 técnicos / 500 visitas (`FieldLimits`).

**Divergências**

1. FC: otimização **multi-técnico** comercializada; LocERP: optimize mobile/dispatch focado por colaborador/dia (advanced module).
2. LocERP: rota turn-by-turn in-app (OSRM); FC: histórico GPS + otimizador VRP (navegação integrada não equivalida 1:1 no recovery).
3. Retenção GPS: ambos ~40 dias (FC janela filtro rotas; LocERP `GPS_ROUTE_RETENTION_DAYS`).

**Situação:** Parcial

---

### CMP-018 / FC-DOM-010 — Orçamentos no mobile

**Field Control:** rotas `/quotation`, `/quotations`; `QuotationsQuery`, `SaveOrderQuotationMutation`, despesas de orçamento.

**Gestão Hub:** proposta/orçamento no **ERP web** (`commercial_documents`); sem tela mobile (backlog FLDAUVO-H1-03).

**Situação:** Ausente LocERP (mobile)

---

### CMP-022 / FC-DOM-014 — Estoque de campo

**Field Control:** depósitos, movimentações, requisições, devoluções no app; GraphQL Storage*.

**Gestão Hub:** módulo `stock`; mochila automática (`FieldBackpackService`); API `GET /field/mobile/backpack/balances`; **sem** movimentação/requisição no app técnico.

**Situação:** Parcial

---

### CMP-029 / FC-DOM-021 — GPS e geofence

**Field Control:** background geolocation contínuo; geofence com mutations entry/exit; receiver nativo anti-duplicação.

**Gestão Hub:** `POST /field/gps/batch`; task background Expo + flush (`gpsBackground.ts`); **sem** geofence registrado por visita; gestor vê pins `GET /field/mobile/technicians/locations`.

**Situação:** Parcial

---

### CMP-030 / FC-DOM-009 — Tracking público

**Field Control:** tracking azog; portal warg para chamados.

**Gestão Hub:** `field.public` tracking token + JSON `/status` (poll); share links na visita (`tracking-link`, `en-route-share`); solicitação serviço via link (`service_request` module).

**Divergências**

1. LocERP tracking ligado a **visita/OS** via token; FC portal chamados é produto separado (warg) com slug por conta.
2. LocERP: área cliente login básico (`FieldCustomerAreaController`); FC: módulo área cliente mais amplo (organizações, usuários).

**Situação:** Parcial

---

### CMP-001 — Autenticação app

**Field Control:** QR, OAuth Google/Microsoft, biometria, secure storage.

**Gestão Hub:** e-mail/senha Sanctum (`FieldLoginScreen`); registro device push; demo tenant header web.

**Situação:** Parcial

---

### CMP-042 — App gestor mobile

**Field Control:** recovery enfatiza app **técnico**; gestor pode ser web-only (erros `download-app-required` no painel).

**Gestão Hub:** `field-manager` — resumo/cockpit widgets, lista/calendário despacho, criar visita wizard, mapa técnicos, detalhe visita com dispatch, optimize, notificações.

**Divergências**

1. LocERP entrega **app gestor dedicado** com create visit; FC mobile gestor não documentado como paridade no recovery.
2. FC control-panel web (Gantt/map) richer que resumo mobile LocERP.

**Situação:** Parcial (Superior LocERP no app gestor nativo)

---

### CMP-043 — Cadastro no celular

**Field Control:** criar OS e cliente no app (flags por employee).

**Gestão Hub:** **gestor** cria visita (`CreateVisitScreen` — cliente existente, endereço, tipo, técnico); **técnico** não cria cliente/OS.

**Situação:** Parcial

---

## Web Field Gestão Hub × painel FC (mapeamento rápido)

| FC (web) | Gestão Hub (Inertia / ERP) | Situação |
|----------|----------------------------|----------|
| `/atividades` | `Field/Visits` + O.S. aba visitas | Parcial |
| `/calendario-de-atividades` | `Field/Dispatch/Calendar` | Parcial |
| `/painel-de-controle` | Cockpit aba Campo + Dispatch Map/Timeline | Parcial |
| `/clientes` | `Partners` (clientes) | Superior LocERP |
| `/localizacoes` | Setores/ambientes em endereço parceiro | Parcial |
| `/equipamentos` | `equipments` + `field.assets.qr` | Parcial |
| `/chamados-e-oportunidades` | `Operation/Tickets` Kanban | Parcial |
| `/servicos`, `/produtos` | `Products` + catálogo field | Superior LocERP |
| `/orcamentos` | Propostas/comercial | Superior LocERP |
| `/atividades-recorrentes` | `Field/Recurrences` | Parcial |
| `/planos-de-atividades` | — | Ausente LocERP |
| `/colaboradores` | Parceiros funcionários aba técnico | Parcial |
| `/ausencias` | `Field/Absences` | Equivalente |
| `/veiculos` | Equipamentos `is_company_owned` TQL | Parcial |
| Contratos prazo / violação | SLA `field.modules.sla` | Parcial |
| `/configuracoes` + celular | `Field/Settings/Modules` + mobile settings no módulo | Parcial |
| Integrações Omie/CA | — | Ausente LocERP |
| Audit logs | Activity log Spatie (parcial) | Parcial |
| PMOC | `Field/Pmoc/Import` | Parcial |

---

## API mobile LocERP (superfície entregue)

Rotas em `routes/api.php` (grupo `field.`): bootstrap, me, visits CRUD/transitions/forms/sign/attachments/comments/expenses, gps batch, sync pull/push, mobile pendings/expenses/productivity/backpack, agenda reorder/optimize/route day, dispatch calendar/create/optimize, lookups, notifications, devices register, technicians/locations.

**Ausente vs FC mobile GraphQL:** CRUD cliente, CRUD equipamento install, storage movements/requests, quotations, order line items, geofence mutations, vehicle checkout forms, account feature flags from app.

---

## Só Gestão Hub (Superior LocERP / Ausente FC)

| Item | Descrição |
|------|-----------|
| CMP-045 | **Locação operacional** (envio/retorno, estoque locação) integrada ao mesmo tenant |
| CMP-005 | **ERP completo:** financeiro, fiscal NF-e/NFS-e, compras, PDV, títulos |
| CMP-034 | **Realtime** despacho via Soketi (`field.dispatch`) |
| CMP-044 | **Billing master** licenças Field (`FieldLicenseBilling*`, NFS-e rascunho tenant) |
| CMP-039 | **Copiloto IA** por tela + `QueryFieldVisitsTool` (FC: smart rewrite pontual) |
| Construtor | Páginas IA customizadas (fora escopo FC) |

---

## Priorização sugerida (lacunas FC → LocERP)

Ordem alinhada a [08-backlog.md](08-backlog.md) épico Auvo/Field:

1. **CMP-022** — baixa peça na visita (stock mobile).
2. **CMP-018** — orçamento leve app técnico.
3. **CMP-041** — pesquisa satisfação / rating pós-visita.
4. **CMP-032** — ampliar pull offline (catálogo mínimo) se ICP exige offline longo.
5. **CMP-029** — geofence/check-in automático por raio (opcional).
6. **CMP-025** — planos de atividade FC (se PMOC/planos forem diferencial).

---

## Referências de código LocERP (amostra)

| Área | Arquivo |
|------|---------|
| Sync | `app/Http/Controllers/Api/V1/Field/FieldSyncApiController.php` |
| Visita API | `app/Http/Controllers/Api/V1/Field/FieldVisitApiController.php` |
| Limites | `app/Support/Field/FieldLimits.php` |
| Transições mobile | `app/Support/Field/FieldVisitTransitionCatalog.php` |
| Checklist | `app/Support/Field/FieldVisitMobileCompletionChecklist.php` |
| Módulos | `app/Services/Field/FieldModuleRegistry.php` |
| App técnico sessão | `apps/field-technician/src/context/FieldSessionContext.tsx` |
| App gestor sessão | `apps/field-manager/src/context/ManagerSessionContext.tsx` |
