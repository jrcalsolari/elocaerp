# Field Control — inventário funcional (recovery)

Documento derivado de engenharia reversa em `/home/junior/fieldcontrol-recovery` (docs 01–05 + código recuperado). Descreve **o que o produto Field Control faz**, com sub-capacidades verificáveis — não prescreve stack de reconstrução.

**Data:** 2026-10-25  
**Confiança:** Alta no painel web (source maps) e schema SQLite mobile; Média em detalhes de backend (inferido dos clientes); Média no bundle mobile minificado.

**Índice cruzado:** pares de comparação com Gestão Hub em [22-fieldcontrol-vs-locerp-funcional.md](22-fieldcontrol-vs-locerp-funcional.md) (`CMP-###` ↔ `FC-DOM-###`).

---

## Modelo mental do domínio

| Field Control | Papel |
|---------------|--------|
| **Order (OS)** | Documento de serviço: endereço, cliente, serviço, formulários, materiais, equipamentos, prazos, assinaturas, orçamentos embutidos |
| **Task (atividade)** | Unidade de trabalho do técnico: agendamento, execução, status, GPS, veículo, despesas, rating |
| **Customer + Location** | Cliente com múltiplos locais; setores e ambientes no local |
| **Employee** | Colaborador de campo (distinto de **User** = login/permissões) |

SQLite local do app espelha ~108 tabelas para operação offline-first.

---

## Mapa do painel web (ui-router)

52 estados mapeados; URLs principais:

| Estado | URL (path) | Foco funcional |
|--------|------------|----------------|
| `app.tasks` | `/atividades` | CRUD/listagem de tarefas de campo |
| `app.calendar` | `/calendario-de-atividades` | Agenda calendário (V1/V2), drag-and-drop, filtros |
| `app.control-panel` (+ main/gantt/list/map) | `/painel-de-controle`, `/listagem`, `/mapa` | Operação do dia (4 visões) |
| `app.routes` | (histórico rotas — doc 02) | Trajeto GPS por colaborador/dia |
| `app.customers` | `/clientes` | CRM clientes, mapa, import Omie/Conta Azul |
| `app.locations` | `/localizacoes` | Locais de atendimento |
| `app.equipments` / `app.equipment-types` | `/equipamentos` | Equipamentos instalados + tipos |
| `app.tickets` (+ thread) | `/chamados-e-oportunidades` | Chamados/oportunidades (beta → app novo) |
| `app.service-orders` | `/ordens-de-servico` | Legado/stub |
| `app.work-services` | `/servicos` | Catálogo serviços (Omie, IA rewrite) |
| `app.services` | `/tipos-de-os` | Tipos de OS |
| `app.products` / `app.product-types` / `app.products-services` | `/produtos`, etc. | Produtos e tipos |
| `app.quotations` | `/orcamentos` | Orçamentos comerciais |
| `app.plans` / `app.plans-types` | `/planos-de-atividades` | Planos de manutenção |
| `app.recurrences` | `/atividades-recorrentes` | Recorrências |
| `app.employees` | `/colaboradores` | RH colaboradores, licenças, credenciais app |
| `app.absences` | `/ausencias` | Ausências |
| `app.vehicles` / `app.vehicles-usage` | `/veiculos`, `/historico-de-uso` | Frota e histórico |
| `app.deadline-contracts` / `app.deadline-violations-reasons` | contratos SLA / motivos violação | |
| `app.audit-logs` | logs auditoria | Eventos em serviço dedicado |
| `app.devices` | dispositivos móveis | |
| `app.exports` | exportações em lote | |
| `app.modules` | marketplace add-ons | Feature-gating por plano |
| `app.subscription` | `/configuracoes/assinatura` | Assinatura SaaS Field Control |
| `app.bootstrap` | `/configuracoes-iniciais` | Onboarding conta |
| `app.settings` (+ 8 sub) | `/configuracoes`, integrações, dev, **celular** | Hub de configuração |

Vários módulos redirecionam para frontend novo (`mordor2`) via feature flags — comportamento documentado no recovery pode ser **legado**.

---

## FC-DOM-001 — Autenticação, conta e onboarding

**Superfícies:** painel web, app mobile, portal cliente (parcial).

**Ações**

1. Login e-mail/senha; recuperação e confirmação de e-mail (`app.auth-*`).
2. SSO Microsoft (Azure AD) e Google no mobile (OAuth2 + secure storage).
3. Login por QR code (assets `login/qrcode.jpg` no app).
4. Biometria para desbloqueio (permissões Android).
5. Bootstrap inicial da conta (`app.bootstrap`).
6. Gestão de assinatura SaaS: plano, renovação, métodos de pagamento, faturas (tela subscription; billing via gateway).
7. Convite de usuários, senha temporária para técnico (`EmployeeCredentialsDialog`).

**Regras**

- Ativação/inativação de **funcionário** isolada do CRUD geral (serviço de identidade dedicado no recovery).
- Limite de colaboradores contratados exibido na listagem de employees.

**Config**

- `auth_settings` na conta; flags beta por conta.

**Dados:** `accounts`, `users`, `permissions`, `employees`.

**Evidência:** `docs/01-arquitetura-e-backend.md` (blackgate); `SettingsController`; mobile plugins OAuth/biometria.

---

## FC-DOM-002 — Configurações globais e app celular (remoto)

**Superfícies:** painel `app.settings.*`, especialmente `app.settings.cellphone` (`/aplicativo-do-celular`).

**Ações**

1. Feature flags por conta (OS beta, custom fields, equipamentos em orçamento, QR público, auto-aceite ticket, etc.).
2. API Keys (máx. 5) e Webhooks (máx. 5) para integradores.
3. Configuração de impressão de OS.
4. Ordenação de colaboradores no Gantt.
5. Integrações Omie e Conta Azul (sub-rota integrações).
6. **Toggles mobile** (muitos por lista de `employeeIds`):
   - `mobileAllowCreateOrders` / criar OS para outros colaboradores
   - `mobileListCustomersOn` / `mobileAllowCreateCustomers`
   - `mobileRequireLocationOn` + `mobileRequireLocationEmployeeIds`
   - `mobileShowPendingTasksOn` + lista de ids
   - `mobileStartTaskSimultaneouslyOn` / `Today` / `ThreeMonths` (conflito de agenda)
   - `mobileBrowseBackAndForwardActivitiesListAllowedDays` (navegar dias na agenda)
   - `mobileNotifyGeolocationDisabledOn`
   - `mobileAllowEditCustomFields` (+ ids)
   - `mobileTicketsOnEmployeeIds`
   - `mobileUpdateTaskAfterCompleted` + status alvo
   - `mobileCustomTaskCardEnabled` / `mobileCustomTaskCardConfig`
   - `mobileImagePhotoWatermarkConfig`
7. Notificar quando geolocalização desligada (`mobileNotifyGeolocationDisabledUserIds`).

**Regras**

- Desligar “listar clientes” desliga criar cliente em cascata.
- Desligar “criar OS” limpa ids e opção “criar para outros”.

**Dados:** configuração JSON em `accounts.configuration`.

**Evidência:** `SettingsController.controller.js` (chaves `mobile*` listadas na investigação).

---

## FC-DOM-003 — Clientes e CRM

**Superfícies:** web `/clientes`; mobile `/customer`; portal área do cliente.

**Ações**

1. Datatable server-side: busca rica (nome, telefone, e-mail, documento, endereço, labels, Omie, datas primeira/última OS, rating, território, custom fields).
2. Vista mapa de clientes.
3. Dialog de cliente (~1900 linhas): validação duplicidade nome/documento; múltiplos telefones/e-mails; CEP + geocode + território; múltiplos **locations** paginados; anexos compartilháveis com cliente; templates de relatório (OS/orçamento); timeline change log; export Omie/Conta Azul.
4. Import manual/automática Omie e Conta Azul.
5. **Área do Cliente B2B:** ativar organização, convidar usuários finais, ativar/desativar.
6. Mobile: `CustomersQuery`, `CustomerQuery`, `CreateCustomerMutation`, `UpdateCustomerCustomFieldsSchemaMutation`.

**Regras**

- Flag de negócio `metadata.sammathnaur` = cliente corporativo/B2B (afeta recorrência e outras regras).
- Mapeamento BR↔Omie extenso (UF, etc.).

**Dados:** `customers`, `customers_*`, `customer_custom_fields`, `territories`, `locations_*`.

**Evidência:** `CustomersController`, `CustomerDialogController`; GraphQL `CustomerGetOneQuery`, `CustomerSearchQuery`.

---

## FC-DOM-004 — Locais, setores e ambientes

**Superfícies:** web `/localizacoes`; mobile `/location`, `/location-environment`, `/location-sector`.

**Ações**

1. CRUD de locais vinculados a clientes.
2. Setores e ambientes por local.
3. Anexos de local.
4. Vínculo de OS a setor/ambiente (`orders_locations_sectors`, `orders_locations_environments`).
5. Mobile: `LocationSearchQuery`, `LocationSectorsQuery`, `LocationEnvironmentsQuery`, etc.

**Dados:** `locations`, `locations_sectors`, `locations_environments`, `locations_attachments`, `locations_territories`.

---

## FC-DOM-005 — Catálogo: serviços, produtos, tipos de OS

**Superfícies:** `/servicos`, `/produtos`, `/tipos-de-os`, `/produtos-e-servicos`.

**Ações**

1. **Work services:** datatable, import/export Omie (fila rate-limit 4 req/s e 240 req/min), export e-mail, **Smart Rewrite** (IA) em descrições.
2. Tipos de produto/serviço; arquivar; locked.
3. Formulários vinculados a serviços (`services_forms`, `services_n_forms`).
4. Custom fields em serviços.

**Regras**

- Estourar rate Omie → erro 425 e bloqueio temporário na conta Omie do cliente.

**Dados:** `products_services`, `products_types`, `services`, `services_custom_fields*`.

**Evidência:** `WorkServicesController`; `WorkServiceByIdQuery`; camada `omie*Api`.

---

## FC-DOM-006 — Ordens de serviço (Order)

**Superfícies:** painel (dialogs), mobile `/ticket`, `/save-order`.

**Ações (OrderDialog ~6858 linhas — amostra verificada)**

1. Criar/editar OS: endereço (Google/CEP), cliente, serviço, labels, custom fields.
2. Agendar **tasks** na mesma OS (flag beta `create-order-with-tasks`).
3. Anexos; comentários; pendências com paginação (`loadMorePendencies`).
4. Equipamentos na OS (limite **150** por task referenciado no dialog).
5. Produtos/serviços/linhas na OS: `SaveOrderProductMutation`, `SaveOrderServiceMutation`, deletes correspondentes.
6. Orçamentos na OS: `SaveOrderQuotationMutation`, `DeleteOrderQuotationMutation`.
7. Materiais (`orders_materials`), part units (`orders_part_units`), warranties (`orders_warranties`).
8. Formulários da OS (`orders_forms*`, respostas).
9. Assinaturas múltiplas (`orders_signatures`).
10. Prazos/deadlines (`orders_deadlines`).
11. Enviar link de impressão; sincronização incremental (`OrderSynchronizationsQuery`, `UpdateOrderSynchronizationMutation`).
12. Change logs (`OrderChangeLogsQuery`).
13. Acordos de serviço e estágios (`order_service_agreements*`).

**Regras**

- OS pode estar archived/locked.
- Identificador sequencial configurável.

**Dados:** tabela central `orders` + ~20 tabelas filhas (ver SQLite).

**Evidência:** `OrderDialogController`; `OrdersGetOneQuery`, `OrdersSearchQuery`.

---

## FC-DOM-007 — Tarefas / atividades de campo (Task)

**Superfícies:** `/atividades`, calendário, painel de controle, app mobile `/task`, `/tasks`, `/pending-tasks`.

**Ações**

1. Listagem datatable com filtros avançados.
2. CRUD task: data/hora, tipo, colaborador(is), estimativas, status, rating.
3. Múltiplos employees por task (`tasks_employees`).
4. Eventos e logs (`tasks_events`, `tasks_logs`, `tasks_change_logs`).
5. Despesas na task (`tasks_expenses`); veículo (`task_vehicles`).
6. Atualização via `TasksUpdateMutation`; anexos `TasksAttachmentUpdateMutation`.
7. Enviar link de avaliação pós-serviço (`TasksSendRatingLinkMutation`).
8. Busca calendário V1/V2; painel (`TasksSearchForControlPanelQuery`, `TasksSearchForCalendarV2Query`).
9. **Geofence:** `RegisterEmployeeTaskGeofenceEntryMutation`, `RegisterEmployeeTaskGeofenceExitMutation`.
10. Mobile: classificações de status (`TaskStatusClassificationsQuery`), estimativas (`TasksEstimationQuery`).

**Regras**

- Validador `validateEmployeeIsInMoreThanOneTaskAtTheSameTime` (overlap no mesmo dia).
- Config mobile impede iniciar múltiplas tasks simultâneas (por colaborador/conta).

**Dados:** `tasks`, `task_types`, `tasks_*`.

---

## FC-DOM-008 — Agenda, calendário e painel operacional

**Superfícies:** calendário, control-panel (4 modos), histórico rotas.

**Ações**

1. Calendário: navegação período, criar/editar task, **drag-and-drop** altera data/hora, paginação “mais tarefas”, deep link `?dia=`.
2. Filtros: cliente, identificador, serviços, labels, status, funcionários ativos com contrato.
3. Tooltip: status, serviço, labels, estrelas rating, horário, funcionário, local.
4. Painel de controle: visões principal, Gantt, lista, mapa — despacho visual do dia.
5. **Otimizador de rotas (VRP):** dialog 3 passos, cota de uso, tier “advanced”, integração serviço externo de roteirização; “comprar créditos”.
6. Histórico de rotas: mapa Leaflet, Gantt da rota, alerta se >15% pontos GPS baixa precisão, janela **40 dias**.

**Regras**

- Contas específicas com tratamento hardcoded no otimizador (IDs documentados no recovery).

**Evidência:** `CalendarController`, `ControlPanel*`, `RoutesController`, `RouteOptimizerDialogController`.

---

## FC-DOM-009 — Chamados / tickets e portal warg

**Superfícies:** `/chamados-e-oportunidades`; portal `fieldcontrol.app`.

**Ações**

1. Listagem tickets; thread por id; aceitar/cancelar; anexos; motivos cancelamento.
2. GraphQL `TicketsQuery`, `MarkTicketAsAccepted`.
3. Config módulo tickets (slug único por conta, serviços expostos no portal).
4. Flags: exigir endereço; exigir série/modelo equipamento (cuidado com chave legada no save).
5. Redirecionamento para app novo quando beta flag ativa.

**Evidência:** `TicketController`, `TicketsModuleService`, `docs/02-painel-web-admin.md`.

---

## FC-DOM-010 — Orçamentos (Quotations)

**Superfícies:** `/orcamentos`; mobile `/quotation`, `/quotations`.

**Ações**

1. CRUD orçamento; despesas do orçamento; arquivar/desarquivar.
2. Enviar link; export Omie (`MarkQuotationExportedToOmieMutation`).
3. Mobile: `QuotationsQuery`, `SaveOrderQuotationMutation`, despesas.

**GraphQL web:** `CreateQuotationMutation`, `UpdateQuotationMutation`, `QuotationsSearchQuery`, etc.

**Dados:** `quotations`, `quotations_expenses`.

---

## FC-DOM-011 — Planos e recorrências

**Superfícies:** `/planos-de-atividades`, `/tipos-de-planos`, `/atividades-recorrentes`.

**Ações**

1. Planos de atividade: CRUD, arquivar, logs (`PlansGetLogsQuery`).
2. Recorrências: criar/atualizar (`RecurrencesCreateMutation`, `RecurrencesUpdateMutation`); change logs.
3. Geração automática de tasks (motor de recorrência — inferido + geocoding recurring POST).

**Dados:** planos/recurrences no backend; tasks geradas.

---

## FC-DOM-012 — Equipamentos

**Superfícies:** web equipamentos; mobile `/equipment`; timeline dedicada (serviço carchost).

**Ações**

1. CRUD equipamento; tipos; custom fields; labels; anexos; logs.
2. Instalar/desvincular no local/cliente (`InstallEquipmentMutation`, mobile).
3. QR code / leitura barcode (ML Kit).
4. Formulários por tipo de equipamento.

**Dados:** `equipments*`, `equipment_types*`.

**Mobile ops:** `EquipmentsQuery`, `CreateEquipmentMutation`, `UpdateEquipmentMutation`.

---

## FC-DOM-013 — Peças, materiais e unidades (Part / Part unit)

**Superfícies:** mobile `/part`, `/create-part-unit`.

**Ações**

1. Catálogo de peças e tipos; custom fields; vínculo a tipos de equipamento.
2. Unidades serializadas/patrimônio (`part_units`, change logs).
3. Materiais consumidos (`materials`, `orders_materials`).

**Dados:** SQLite `parts`, `part_types`, `part_units*`, `materials`.

---

## FC-DOM-014 — Estoque de campo (Storage / mochila)

**Superfícies:** mobile `/storage`, `/storage-product`, `/storage-movement`, `/storage-movements`, `/storage-movement-refund`, `/storage-request`.

**Ações**

1. Depósitos do colaborador (`storages`, `storages_products`).
2. Movimentações (`storages_movements`).
3. Requisições de material (`storage_requests`, `storage_requests_part_units`).
4. Devoluções (`storage-movement-refund`).
5. GraphQL mobile: `StorageProductsQuery`, `StorageMovementsQuery`, `StorageRequestsQuery`, `EmployeeHasStorageQuery`.

**Regras**

- Estoque ligado a employee; produto com QR no catálogo.

---

## FC-DOM-015 — Veículos e frota

**Superfícies:** web `/veiculos`, `/historico-de-uso`; mobile `/vehicle`, `/vehicles`.

**Ações**

1. Cadastro frota (painel; **não** espelhado como tabela `vehicles` no SQLite — uso via API).
2. Vincular veículo à task (`task_vehicles`, `TaskVehicleQuery`).
3. Formulários de veículo (`VehicleFormQuery`, `forms_answers_vehicles*`).
4. Histórico de uso (`VehicleUsageQuery`).

---

## FC-DOM-016 — Despesas e reembolsos

**Superfícies:** mobile `/reimbursements`; despesas em task/OS.

**Ações**

1. Lançar despesas (`expenses`, `tasks_expenses`).
2. Fluxo **reembolso** ao técnico (`reimbursements` — distinto de simples despesa).
3. Mobile `ExpensesQuery`.

**Nota:** Gestão Hub unifica em `field_expenses` com alocação — ver CMP-016 no doc 22.

---

## FC-DOM-017 — SLA, prazos e violações

**Superfícies:** contratos de prazo, motivos violação; indicadores SLA no app (ícones at-risk, violated, etc.).

**Ações**

1. Contratos de prazo (`deadline_contracts`, `sla_contracts`, `order_service_agreements`).
2. Motivos de violação (`deadline_violations_reasons`, `sla_grounds_violation`).
3. Deadlines na OS (`orders_deadlines`).

**Dados:** tabelas SLA no SQLite + painel `DeadlineContractsController`.

---

## FC-DOM-018 — Colaboradores, skills, ausências, territórios

**Superfícies:** `/colaboradores`, `/ausencias`; territórios no cliente/endereço.

**Ações**

1. Employee dialog: jornada com **turno noturno** (comparação cruzando meia-noite); tipos de serviço atendidos; CPF duplicado; credenciais app; demitir/readmitir.
2. Upgrade de licenças (sidenav).
3. Ausências (`AbsencesSearchQuery`, `AbsencesGetOneQuery`).
4. Skills (`skills` SQLite); territórios (`territories`, `employees_territories`, `TerritoriesSearchQuery`, `TerritoriesByCoordinatesQuery`).
5. Devices vinculados (`app.devices`).

**Regras**

- Conflito de agenda entre tasks (ver FC-DOM-007).

---

## FC-DOM-019 — Formulários dinâmicos e checklists

**Superfícies:** OS, task, equipamento, veículo; mobile ícones checklist/form.

**Ações**

1. Builder de formulários (perguntas/opções); respostas versionadas (`forms_answers_v37` legado).
2. Formulários por serviço; respostas na OS e na task.
3. Mobile: `FormsQuery`, `FormQuery`, `FormAnswersQuery`.

---

## FC-DOM-020 — Execução mobile: mídia, assinatura, anexos

**Superfícies:** app técnico.

**Ações**

1. Câmera, galeria, file picker, **editor de vídeo** (plugin dedicado).
2. Assinatura (`signature_pad` / angular-signature-pad no stack mobile).
3. Anexos tipados (`attachments` SQLite) ligados a task/order/form.
4. Marca d'água configurável em fotos (`mobileImagePhotoWatermarkConfig`).
5. Flash/ scanner barcode.

**Plugins:** Camera, Video Editor, ML Kit barcode, File Picker.

---

## FC-DOM-021 — GPS, rastreamento e geofencing

**Superfícies:** app (background geolocation), painel mapas, histórico rotas.

**Ações**

1. Rastreamento contínuo em background (Transistorsoft); geofence entry/exit registrados via mutations.
2. **NativeGeofenceReceiver:** em background trata nativo; em foreground JS trata (evita duplo processamento).
3. Serviço de tracking: última posição + histórico (inferido azog no recovery).
4. Atualizar flag geolocalização por employee (`UpdateEmployeeGeolocationEnabledMutation`).

**Regras**

- Permissões Android extensas (background location, activity recognition, foreground service).

---

## FC-DOM-022 — Offline-first e sincronização

**Superfícies:** app mobile (SQLite + workers).

**Ações**

1. Toda mutação grava localmente primeiro.
2. Fila `sync_requests`: name, method, url, payload, status, retries.
3. Fila separada `sync_request_files_to_upload` para binários.
4. Log `offline_errors`; preferências locais.
5. Background fetch + background task drenam filas com app fechado.
6. Pull incremental de OS/planos (`OrdersSearchForPlansQuery`, `OrderSynchronizationsQuery`).

**Dados:** motor sync + 108 tabelas espelhadas.

**Evidência:** `docs/03-app-mobile.md`, `docs/04-modelo-de-dados.md`, `sqlite_local_schema.sql`.

---

## FC-DOM-023 — Notificações

**Superfícies:** app `/notifications`; painel.

**Ações**

1. Push (FCM); tabela local `notifications`.
2. Web push VAPID (painel); tempo real (socket inferido).
3. Mobile: `subscribeMutation` / `unsubscribeMutation`; `EmployeeDeviceRegistrationMutation`.

---

## FC-DOM-024 — Relatórios, impressão e templates

**Superfícies:** painel; templates por cliente.

**Ações**

1. Endpoint genérico de relatórios (`GET /reports?...`).
2. Template customizado por cliente (OS e orçamento).
3. Config impressão OS (sidenav dedicado).
4. Enviar link de impressão da OS.

**Nota:** Não é BI completo — geração documental parametrizável.

---

## FC-DOM-025 — Integrações ERP e financeiras

**Superfíces:** settings integrações; fluxos em clientes/produtos/OS/orçamentos.

**Ações**

1. **Omie:** dezenas de sub-APIs (cliente, produto, serviço, OS, pedido, LC116, etc.) com cache e fila rate-limit.
2. **Conta Azul:** OAuth2 + sync via gateway integrações.
3. Export/import manual e automático; telas de erro de sync.
4. Europ Assistance (aceite solicitações externas) — integração parceiro.

---

## FC-DOM-026 — Auditoria e change logs

**Superfícies:** `/logs-de-auditoria`; timelines em dialogs.

**Ações**

1. Audit log global: filtros ação, recurso, usuário, IP, data; detalhe humanizado.
2. Change logs por entidade (customer, employee, product, order, recurrence, plan, task): delta old/current + snapshot.

---

## FC-DOM-027 — IA (Smart Rewrite)

**Superfícies:** catálogo work-services.

**Ações**

1. Histórico e sugestão de reescrita de textos (serviço gandalf no recovery).

---

## FC-DOM-028 — Produtividade e resumo do técnico

**Superfícies:** mobile `/productivity`, `/summary`.

**Ações**

1. Indicadores de produtividade do colaborador.
2. Dashboard/resumo (`/summary`).

---

## FC-DOM-029 — Módulos contratáveis (marketplace)

**Superfícies:** `app.modules`; sidenavs consultam assinatura.

**Ações**

1. Habilitar add-ons: roteirização avançada, estoque, equipamentos, veículos, área cliente, smart rewrite, peças, prazos, requisições estoque, vídeos, etc.
2. Bloqueio UI se plano não inclui módulo.

---

## FC-DOM-030 — App mobile: rotas de navegação (Angular)

Rotas preservadas no bundle (doc 03 + investigação):

`/login`, `/menu`, `/notifications`, `/profile`, `/support`, `/map`, `/customer`, `/location`, `/location-environment`, `/location-sector`, `/equipment`, `/ticket`, `/tickets`, `/task`, `/tasks`, `/pending-tasks`, `/save-order`, `/quotation`, `/quotations`, `/part`, `/create-part-unit`, `/storage*`, `/vehicle`, `/vehicles`, `/reimbursements`, `/productivity`, `/summary`, `/configurations`.

---

## FC-DOM-031 — GraphQL mobile (55 operações nomeadas)

Lista completa extraída do `main.js` beautified:

`AccountFeatureFlagsQuery`, `CreateCustomerMutation`, `CreateEquipmentMutation`, `CustomerQuery`, `CustomersQuery`, `DeleteOrderProductMutation`, `DeleteOrderQuotationMutation`, `DeleteOrderServiceMutation`, `EmployeeDeviceRegistrationMutation`, `EmployeeHasStorageQuery`, `EmployeesQuery`, `equipmentQuery`, `EquipmentsQuery`, `EquipmentTypeQuery`, `ExpensesQuery`, `FormAnswersQuery`, `FormQuery`, `FormsQuery`, `InstallEquipmentMutation`, `InstallEquipmentsMutation`, `LocationAttachmentQuery`, `LocationEnvironmentQuery`, `LocationEnvironmentsQuery`, `LocationQuery`, `LocationSectorsQuery`, `LocationsQuery`, `OrderQuery`, `OrdersQuery`, `ProductsQuery`, `QuotationsQuery`, `RegisterEmployeeTaskGeofenceEntryMutation`, `RegisterEmployeeTaskGeofenceExitMutation`, `SaveOrderProductMutation`, `SaveOrderQuotationMutation`, `SaveOrderServiceMutation`, `StorageMovementsQuery`, `StorageProductsQuery`, `StorageRequestsQuery`, `StoragesQuery`, `subscribeMutation`, `TasksEstimationQuery`, `TasksQuery`, `TaskStatusClassificationsQuery`, `TaskTypesQuery`, `TaskVehicleQuery`, `unsubscribeMutation`, `UpdateAccountFeatureFlagMutation`, `UpdateCustomerCustomFieldsSchemaMutation`, `UpdateEmployeeGeolocationEnabledMutation`, `UpdateEquipmentMutation`, `UpdateOrderLabelsMutation`, `VehicleFormQuery`, `VehicleQuery`, `VehiclesQuery`, `VehicleUsageQuery`.

---

## FC-DOM-032 — GraphQL painel web (amostra representativa)

**Queries (55 arquivos constant):** inclui `TasksSearchForCalendarV2Query`, `OrdersSearchForPlansQuery`, `OrderSynchronizationsQuery`, `OrderRoutesQuery`, `CustomerGetOneQuery`, `EquipmentsSearchQuery`, `QuotationsSearchQuery`, `RecurrencesSearchQuery`, `PlansSearchQuery`, `TerritoriesByCoordinatesQuery`, etc.

**Mutations (22 arquivos):** `TasksUpdateMutation`, `CreateQuotationMutation`, `RecurrencesCreateMutation`, `LinkAttachmentsOnOrderMutation`, `TasksSendRatingLinkMutation`, `EmployeesAddToTaskTypeMutation`, etc.

---

## Lacunas conhecidas da extração

1. Backend real não recuperado — contratos inferidos dos clientes.
2. Telas já migradas para `mordor2` (tickets, calendário, clientes, rotas, employees betas).
3. Call-sites exatos de alguns fluxos barcode no mobile (minificação).
4. Host `narchost` no mobile sem contexto legível.

---

## Referências no recovery

| Path | Conteúdo |
|------|----------|
| `fieldcontrol-recovery/docs/README.md` | Índice e confiança |
| `docs/01-arquitetura-e-backend.md` | Microsserviços inferidos |
| `docs/02-painel-web-admin.md` | Sitemap e domínios web |
| `docs/03-app-mobile.md` | Rotas, plugins, sync |
| `docs/04-modelo-de-dados.md` | Entidades orders/tasks |
| `docs/05-guia-de-reconstrucao.md` | Regras críticas |
| `source/mobile-app/sqlite_local_schema.sql` | 108 tabelas |
| `source/web-admin/app-modules/` | Código painel |
