# Gestão Hub — Guia de implementação para agentes de IA

Documento **canônico de implementação**. Antes de criar tela, rota, modal, migration ou service, leia as seções relevantes aqui e o código de referência citado. Não invente tabelas, rotas `create`/`edit` como páginas, nem axios para HTTP de tela.

Complementa (não substitui):

| Fonte | Quando usar |
|-------|-------------|
| [01–16 em `docs/`](README.md) | RF, RN, glossário, estados, backlog, fiscal |
| [`.cursor/rules/`](../.cursor/rules/) | Realtime, testes, consultar doc oficial |
| Código citado neste guia | Fonte da verdade da versão instalada |

---

## 1. Stack e ambiente

| Camada | Tecnologia |
|--------|------------|
| Backend | Laravel 13, PHP 8.3+, Pest 4 |
| Frontend | React 18 + Inertia 2 + Vite + Tailwind + Ziggy (`route()`) |
| Multi-tenant | stancl/tenancy 3 — **database-per-tenant** (MySQL) |
| Permissões | Spatie Permission no **banco tenant** (`tenant_members` + roles locais); login/`users` no central; perfis Super/Administrador com acesso total implícito |
| Auditoria | Spatie Activity Log |
| Realtime | Soketi + Broadcasting (`BROADCAST_CONNECTION=pusher`) + Echo |
| Auth API | Sanctum (first-party) + Passport (OAuth terceiros) em `/api/v1/*` |
| Dev | Laravel Sail — app em `http://localhost`, Mailpit `:8025`, Soketi `:6001` |

**Demo:** `admin@gestaohub.test` / `password` (usuário **master**). Tenant `demo` em `http://demo.localhost` (adicione `127.0.0.1 demo.localhost` no `/etc/hosts`). Usuários comuns acessam somente tenants em que estão vinculados (`tenant_user`); master acessa qualquer tenant.

**Multi-tenant (central):** `users.is_master`, pivot `tenant_user`, cadastro de empresas em `platform.tenants.index` (somente master). Criação via `TenantProvisioningService` (cadastro central + domínio + admin) e `ProvisionTenantJob` (CreateDatabase + migrations com progresso + seed). Seeders (`DemoTenantSeeder`) continuam no pipeline síncrono stancl (`TenantCreated` → DB + migrate). Exclusão pelo mesmo service (`$tenant->delete()` → `TenantDeleted` → `DeleteDatabase`); não usar `HandlesModelDeletion` (é entidade de plataforma).

**HTTP de tela:** só Inertia (`useForm`, `router.visit`/`reload`/`get`, `Link`). Axios **somente** no authorizer do Echo (`resources/js/echo.js`). Lookups usam rotas Inertia/`api/lookup/*` autenticadas, não fetch solto.

**IDs:** models de negócio estendem `App\Models\Model` (`HasUuids`). PK UUID. Muitas entidades também têm `uuid` público separado.

**i18n:** interface e validação em pt-BR. Ícones Font Awesome (`fa-solid fa-{nome}`).

---

## 2. Princípio de unificação (não crie tabela paralela)

O ERP **reutiliza poucas tabelas-núcleo** discriminadas por `type`, flags ou STI. Criar `quotations`, `sales`, `tickets`, `shipments` (tabela física) ou `accounts_receivable` é **erro de arquitetura**.

### 2.1 Mapa das tabelas unificadas

| Tabela | Discriminador | O que unifica | Models / telas |
|--------|---------------|---------------|----------------|
| `partners` | flags `is_lead`, `is_client`, `is_supplier`, `is_carrier`, `is_representative`, `is_employee` | Lead, cliente, fornecedor, transportadora, representante, funcionário | `Partner` + rotas `partners.{papel}.*` |
| `products` | `is_service` + `control_mode` | Produto físico, serviço, kit, imóvel | `Product`; rotas `products.*` vs `services.*` |
| `commercial_documents` | `type` (`CommercialDocumentType`) | Negociação, proposta, orçamento, locação, venda, compra, cotação compra, O.S., **chamado**, **devolução de venda**, **reserva**, **envio**, **retorno de locação**, **vistoria** | `CommercialDocument`; **contrato** = locação (`type=rental`); logística = `reservation` \| `shipment` \| `rental_return` \| `inspection` |
| `commercial_document_items` | — | Linhas comerciais e itens operacionais (`asset_id`, `condition` em envio/retorno/reserva) | |
| `commercial_document_parties` | `role` (`customer`, `supplier`, `carrier`, `salesperson`…) | Partes do documento (transportadora nos envios) | |
| `financial_titles` | `type` (`receivable` \| `payable`) | Contas a receber **e** a pagar | `FinancialTitle`; rotas `financial.titles.receivable` / `.payable` |
| `financial_settlements` | — | Baixas de qualquer título | Estorno em `financial_settlement_reversals` (não apaga a baixa) |
| `fiscal_documents` | `type` (`nfe`, `nfse`, `nfce`, `nf_purchase`, `rental_invoice`) | NF-e, NFS-e, NFC-e, NF compra, **fatura de locação** | Fatura ≠ NFS-e |
| `stock_movements` | `type` + `track` (`sale` \| `rental`) | Ledger: venda vs frota/locação | |
| `status_definitions` | `entity_type` | Catálogo de status por entidade | Tenant pode customizar rótulo/cor |
| `custom_field_definitions` + `custom_field_values` | `entity_type` | EAV; alguns cadastros também têm JSON `custom_fields` | |
| `attachments` | polimórfico `attachable_*` | Anexos de parceiro, produto, título, documento… | trait `HasAttachments` |
| `comments` | polimórfico `commentable_*` | Comentários | |
| `cash_flow_entries` | polimórfico `reference_type/id` | Fluxo de caixa gerado por baixas/transferências | |

### 2.2 O que **não** é tabela própria

| Conceito de tela | Persistência real |
|------------------|-------------------|
| Orçamento / locação / venda / compra / O.S. / chamado | `commercial_documents.type` |
| Contrato (menu Fiscal) | `commercial_documents` com `type=rental` + `ContractService` / templates |
| Devolução de **venda** | `commercial_documents.type=sale_return` |
| Retorno de **locação** | `commercial_documents.type=rental_return` |
| Envio | `commercial_documents.type=shipment` |
| Reserva operacional | `commercial_documents.type=reservation` |
| Vistoria | `commercial_documents.type=inspection` (+ `inspection_checklists`, `damages`) |
| Contas a receber vs pagar | `financial_titles.type` |
| Serviço (cadastro) | `products.is_service=true` |
| PDV venda | `commercial_documents.type=sale` + `pdv_session_id` + `pdv_cash_sessions` |
| Overlay de chamado | `ticket_details` 1:1 com `commercial_documents` (`type=ticket`) |

### 2.3 Relação contratação → operação → financeiro → fiscal

```
Parceiro (N papéis)
    │
    ▼
commercial_documents          ← intenção comercial (type)
    ├── items + parties
    ├── parent_id             ← conversão (orçamento→locação, chamado→O.S.)
    ├── documentos operacionais (reserva / envio / retorno / vistoria) via origin_document_id
    ├── billing_cycles        ← recorrência de locação (≤30d/ciclo)
    ├── financial_titles      ← títulos (receber/pagar)
    │       └── settlements + reversals
    └── fiscal_documents      ← NF / fatura de locação
```

**Nunca** misturar na UI: estoque físico × disponibilidade confirmada × projetada × em risco. Ver [02 — Glossário](02-glossario-do-dominio.md).

### 2.4 STI e aliases de model

| Model | Tabela | Escopo |
|-------|--------|--------|
| `Shipment` | `commercial_documents` | global scope `type=shipment` |
| `ReturnEntry` | `commercial_documents` | global scope `type=rental_return` |
| `OperationalCommitment` | `commercial_documents` | global scope `type=reservation` |
| `Inspection` | `commercial_documents` | global scope `type=inspection` |

Cadeia: `origin_document_id` (locação) e `predecessor_id` (envio → retorno → vistoria). Aliases deprecados (`shipped_at`, `shipment_id`, `movement_id`, `commercial_document_id` no movimento) mapeiam para `occurred_at`, `predecessor_id`, `origin_document_id`.

---

## 3. Bancos: central vs tenant

### Central (`database/migrations/`)

Tenants, domains, users, cache, jobs, OAuth, Sanctum, **permission tables**, catálogos fiscais centrais (NBS, ICMS interestadual, etc. quando aplicável).

### Tenant (`database/migrations/tenant/`)

Todo o negócio. Comentários de coluna são **obrigatórios** (ver [16 — Schema comments](16-schema-comentarios-banco.md)). Novas colunas: comentário inline na migration que cria/altera — sem migration só de comentário.

Helpers: `SchemaComments`, `ColumnCommentBuilder`. Após mudar schema tenant:

```bash
./vendor/bin/sail artisan tenants:migrate-fresh --seed
./vendor/bin/sail artisan schema:check-comments --tenant=demo
./vendor/bin/sail artisan permissions:build-route-map --check
```

### Padrões de coluna

- PK UUID + `SchemaComments::PK`
- Soft delete nas entidades de negócio (`deleted_at`)
- `active` boolean em cadastros auxiliares
- `uuid` público em documentos/movimentos
- Unicidade: `config/schema_uniques.php` + migrations `*_uniqueness_constraints_*`
- Exclusão: `EntityDeletionService` + `HandlesModelDeletion` (bloqueia se houver dependência)
- Cancelamento (não delete) em documentos/títulos: `EntityCancellationService` + `HandlesModelCancellation`
- Reversão preserva original (ex.: `financial_settlement_reversals`)

---

## 4. Domínios de dados (resumo operacional)

### 4.1 Parceiro

Um registro, vários papéis simultâneos (`is_*`). Listagens filtradas por papel em `/partners/{segment}` (`leads`, `clients`, …). Tipo de pessoa: `PartnerType` (`pf`, `pj`, `foreign`, `simplified`).

Filhos: `partner_contacts`, `partner_addresses`, `partner_bank_accounts`, `partner_roles` (histórico). Campos visíveis por papel: `PartnerRoleFieldSchema` + `resources/js/config/partnerRoles.js`.

Merge: `merged_into_id`. Documentos normalizados (`document_digits`).

### 4.2 Produto / bem / estoque

`ControlMode`: `serialized` | `quantity_tracked` | `quantity_untracked` | `service` | `property` | `kit`.

- Seriado → `assets` (S/N, tag, status `AssetStatus`)
- Quantitativo com estoque → `stock_balances` (produto × depósito)
- Sem estoque / serviço → sem saldo fictício
- Kit → `product_bom_items`
- Híbrido locação+venda: `rental_enabled` / `sale_enabled`; ledger `stock_movements.track` (`sale` vs `rental`)

Bens enriquecidos: `asset_types` + `type_attributes`. Medidores: `asset_meters`.

### 4.3 Comercial

`CommercialDocumentType`: `negotiation`, `proposal`, `quotation`, `rental`, `sale`, `purchase_order`, `purchase_quote`, `service_order`, `ticket`, `sale_return`.

Status: `CommercialDocumentStatus` + máquina específica de locação (`RentalStateMachine`). Conversão: `parent_id` + `CommercialDocumentConversionService`. Numeração: `document_sequences` (por filial + tipo).

### 4.4 Operação física

Fluxo: contratado → reservado → alocado → separado → enviado → em posse → retornado → vistoria → disponível.

- Reserva: `commercial_documents.type=reservation` (`commitment_type`, `availability_type`, `reservation_product_id`)
- Envio/retorno locação: `commercial_documents.type=shipment` / `rental_return` + itens em `commercial_document_items`
- Vistoria: `commercial_documents.type=inspection` + `inspection_checklists` + `damages`
- Substituição de bem: `substitutions`
- Manutenção: `maintenances` (bloqueia disponibilidade)

Chamado: documento `type=ticket` + overlay `ticket_details` + `ticket_occurrences` + `ticket_stage_intervals`. SLA: `sla_policies` + janelas `branch_attendance_windows` / `branch_holidays`. Detalhe em rota **própria** `operation.tickets.show` (exceção ao padrão “só overlay na lista”).

### 4.5 Financeiro

Título único; direção = `type`. Origens: manual, documento comercial, ciclo de faturamento, documento fiscal. Baixa N:1. Transferência entre contas: `financial_transfers`. DRE/fluxo: serviços de relatório sobre títulos + `cash_flow_entries`.

Campos extras / obrigatórios de título usam `FormRequiredScope::Receivable|Payable`.

### 4.6 Fiscal

Motor único (`TaxEngineService`). Emissão SEFAZ/prefeitura = **stub v1** com XML interno. Fatura de locação (`rental_invoice`) não é transmissão fiscal. Grupos: `tax_groups` + regras ICMS/PIS/COFINS/IPI/IBS-CBS.

### 4.7 PDV

Cadastro: `pdv_registers` (caixa × filial × conta financeira), `pdv_scales` + canais. Turno: `pdv_cash_sessions` + `pdv_cash_movements`. Venda = `commercial_documents.type=sale`. Shell especial `PdvShell` (não AppShell de listagem). Terminal: `platform.pdv.terminal`.

### 4.8 Transversal

- Status: `status_definitions` (`EntityType`)
- Campos extras: EAV + JSON em partner/product/asset
- Campos obrigatórios de formulário: `form_required_fields` (`FormRequiredScope`)
- Valores padrão de cadastro: `form_field_defaults` (mesmo eixo entity+scope; audience = tipo de pessoa ou `*` para type inicial)
- Layouts de impressão: `print_layouts` + studio
- Construtor / IA: tabelas próprias; telas publicadas entram no menu via `construtorMenu` shared

---

## 5. Arquitetura de código backend

```
routes/web.php          ← rotas autenticadas (tenant via middleware)
app/Http/Controllers/   ← fino: request → service → Inertia/redirect
app/Http/Requests/      ← validação
app/Services/           ← regras de negócio, transições, side-effects
app/Support/Http/       ← ListQuery, TQL, modais, delete/cancel
app/Support/Tql/        ← *TqlFields.php por entidade
app/Models/             ← Eloquent; UUID; soft deletes
app/Enums/              ← backed string + label()
app/Events/             ← broadcast (ShouldBroadcastNow quando UX instantânea)
```

**Proibido:** lógica de negócio no controller; disparar eventos de domínio no controller.

Traits úteis no controller:

| Trait | Uso |
|-------|-----|
| `ResolvesListModalProps` | `_modal=create\|edit\|show` + `_record` |
| `TqlListProps` / `AppliesEntityListFilters` | search + TQL |
| `ListQuery` | sort, paginate, `filters()` |
| `HandlesModelDeletion` / `BulkDestroysModels` | exclusão com guard |
| `HandlesModelCancellation` | cancelamento com guard |
| `FlashesRelationSaved` | modal de lookup aninhado (`_relation_entity`) |
| `InteractsWithRelatedRecordTabs` | abas lazy `?tab=` / `_related_modal` |

Form Requests por store/update. Services por domínio (`PartnerService`, `RentalService`, `SettlementService`, …).

---

## 6. Shell UX — abas de workspace (não substituem a tela)

Layout autenticado: `AppShell` + `WorkspaceTabBar`. Clique no **sidebar não navega com `<Link>`**: chama `openTab({ route, title, icon })`. Abas persistem em `sessionStorage` (`gestaohub.workspace.tabs`). Cockpit (`tabKey=cockpit`) **não fecha**.

Arquivos:

- Menu + metadados de aba: `resources/js/config/routeTabs.js` (`sidebarMenu`, `routeTabMeta`)
- Modal vs aba: `resources/js/config/routePresentation.js`
- Estado: `contexts/WorkspaceTabsContext.jsx`
- Host: `WorkspaceTabPageHost` + `HoistedPageProvider` em `app.jsx`

**Regra de ouro:** rotas que casam `/\.(create|edit|show|wizard)$/` são **modais**, não viram aba. Ao fechar, `guessModalParentRoute` volta para o `.index` pai (`preserveState` + `replace`).

Exceções que **não** são modal de formulário: `profile.edit`, `profile.api-tokens.index`, Construtor studio/página publicada. `fiscal.simulator.index` trata-se como ação modal cujo pai é tributações.

**Toda listagem nova** precisa de entrada em `routeTabMeta` **e** `sidebarMenu` (se for menu). Sem `routeTabMeta`, o título da aba cai no nome cru da rota.

PDV terminal usa `PdvShell`, fora do padrão de listagem.

---

## 7. Padrão de telas

### 7.1 Lista → overlay (padrão dominante)

A URL visível permanece no **index** (só o path, estilo [vue-router-tab](https://github.com/bhuh12/vue-router-tab)). **Proibido** query string na barra de endereço do workspace (`?page=`, `?_modal=`, `?search=`, etc.). Create/edit/show e filtros usam request Inertia com `preserveUrl: true` + estado/cache da aba. Deep-link legado create → `WorkspaceModalRedirect` (path limpo + flash `workspace_modal`). Abrir documento de outra tela → `queueWorkspaceModal` / `openCommercialDocument`.

Estado local: `useWorkspaceModal()` → `{ type, recordId }`.

Reload de props (modal = estado React; parâmetros vão no **body** via `POST /inertia/workspace` + `_target_route`, nunca na URL):

```js
reloadModalProps({ _modal: 'create' })                    // criar
reloadModalProps({ _modal: 'edit', _record: id })         // editar/show
reloadListData({ search, tql, page }, only)              // filtros
```

Backend: `InertiaWorkspaceController` reencaminha para o `index()` (ou equivalente) da rota `_target_route`. Fallback legado: `*.workspace` por módulo (ex.: parceiros).

Backend no `index()` devolve sempre `modalProps` via `resolveListModalProps` / `match ($request->input('_modal'))`.

Frontend:

```jsx
const { modal, openCreate, openModal, closeModal } = useIndexWorkspaceModal(['modalProps']);

<ListCreateModalOverlay modal={modal} modalProps={...} title="Novo …" onClose={closeModal} size="md">
  {(props, onClose) => <XxxForm ... onCancel={onClose} />}
</ListCreateModalOverlay>
<ListEditModalOverlay ... recordKey="record" />
```

Tamanho do modal: `entityPresentation.js` (`md` | `lg` | `xl` | `fullscreen`). Lookups auxiliares = `md`; cadastros ricos / documentos = `fullscreen`.

**Create/edit como página Inertia** (`Xxx/Create.jsx` visitável) só existe em legado ou fluxos especiais (ex.: `commercial.rentals.create` ainda nomeada, mas a UX alvo é overlay na lista). **Não adicione** novas páginas Create/Edit no `routeTabMeta` como aba.

### 7.2 Dois shells de modal

| Componente | Quando |
|------------|--------|
| `CompactFormModal` | sm–xl, cadastros auxiliares |
| `FormModalLayout` + `FullscreenModal` | fullscreen, formulários multi-aba |

Ambos expõem `FormModalContext` (`setFooter`, `setTabBar`, `setHeaderExtra`). `FormActions` no rodapé **fixo** do modal (não no fluxo do form). Abas internas: `ModuleTabsShell` + `FormModalTabBar`.

### 7.3 Listagem

Preferir `ModuleListPage` **ou** o padrão Lookup (`Settings/Lookup/Index.jsx` + `useCrudListPage`).

Toda listagem: busca, TQL (`FilterBuilder`), colunas persistidas (`listStorageKey`), paginação server-side (`useListQuery` + `ListQuery`), ações de linha (`TableRowActions` / `TableRowActionsMenu`), seleção + bulk.

**Loading:** `useListQuery` expõe `loading` (partial reload Inertia via `useListLoading`). Repassar para `ListPageHeader` e `DataTable` (`loading={loading}`) — skeleton quando vazio, overlay + opacidade quando há linhas na tela. Colunas monetárias: `money: true` na definição da coluna (alinhamento à direita automático na `DataTable`).

CRUD simples: `useCrudListPage` (editar + excluir + bulk). Documentos com cancelamento: `useCancelListPage`.

Clique na linha: abre **show** em overlay (não navega). Link de registro: `ListRecordLink`. Status: `StatusBadge` + catálogo shared `statusCatalogs` (Inertia share).

Totais monetários: linha de rodapé da `DataTable` (`columnTotals` + `valueSummary` do conjunto filtrado), **não** cards no topo. A tela (`main`) é quem rola — a tabela **não** tem `max-height` nem scroll vertical próprio. Filtros de status (financeiro, faturamento, disponibilidade) = `ListSummaryChips`. KPIs grandes ficam no cockpit.

**Modo Kanban:** listagens com situação (`status_definitions`) expõem toggle Tabela/Kanban em `ListViewToggle` à **direita** do `ListPageHeader` (junto de Colunas / Mais ações / Novo). Preferência em `localStorage` (`list-view-{listStorageKey}`) + `filters.view` (Inertia; `reloadListData` usa `preserveUrl`). Backend: `KanbanListBuilder` agrupa o **mesmo** `Builder` já filtrado por TQL — não reagrupar a página da tabela. Colunas vêm do catálogo (cor, `show_in_listing`, `blocks_editing` = terminal). Payload: `count` + `sums` do conjunto filtrado, `items` limitados, `has_more`. Clique no card = overlay show existente. Menu do card = **as mesmas ações de linha da tabela**. Arrastar **não** muda situação. Exceção de scroll: o quadro preenche a altura útil (`main` `overflow-hidden`); só a faixa de colunas rola na horizontal; cada coluna rola na vertical. Bordas iguais à `DataTable` (`rounded-lg`). Atalho `Shift+V` alterna a visão. âncoras: `data-tour="tour-view-toggle"` e `data-tour="tour-kanban"`. **Realtime:** canal `tenant.{id}.lists`, evento `.list.record.updated`; `ModuleListPage` recebe `kanbanEntity` e aplica patch local (mover card, atualizar campos, inserir create) via `useKanbanRealtime` + `applyKanbanRecordUpdate` — sem reload Inertia no modo Kanban. Backend: `ListRecordObserver` + `ListRecordBroadcaster`.

### 7.4 Confirmações e impressão

- Ações destrutivas / críticas: `ConfirmDialog` (`useConfirm()`), nunca `window.confirm`
- Impressão: `PrintPreviewModal` + rotas `*.print` / `*.receipt.print` (nova aba/preview, não download cego)

### 7.5 Lookups aninhados (criar entidade relacionada sem sair do form)

`EntityRelationField` + `RelationModalProvider` + `config/relation_entities.php` + `entityRelationModals.js`. Submit envia `_relation_entity`; controller usa `FlashesRelationSaved` para devolver o registro criado ao select.

### 7.6 Abas internas de cadastro vs registros relacionados

No **edit** de parceiro/produto: `ModuleTabsShell` com abas de formulário + abas lazy de relacionados (`RelatedRecordsPanel`, `?tab=`). Registry: `RelatedRecordTabRegistry`. Show do relacionado: `_related_modal=show`. Bem seriado aninhado: `?asset_tab=` / `_asset_modal`.

### 7.7 Exceções conscientes

| Tela | Padrão |
|------|--------|
| Chamado detalhe | rota `operation.tickets.show` fullscreen |
| Studios (etiqueta, print layout, Construtor) | página própria, não overlay de CRUD |
| PDV terminal | `PdvShell` |
| Perfil / tokens API | fora do padrão de aba de módulo |

---

## 8. Checklist — nova listagem CRUD (cadastro auxiliar)

Copiar **Settings/PaymentMethods** ou **Settings/Lookup** (se for lookup genérico).

1. **Migration tenant** com UUID, comments, `active`, timestamps; unique se catálogo.
2. **Model** estende `App\Models\Model`; SoftDeletes se for entidade de negócio.
3. **Enum** se houver `type`/`status` (backed string + `label()`).
4. **`*TqlFields.php`** em `app/Support/Tql/`.
5. **Controller** `index/store/update/destroy/bulkDestroy`:
   - `ListQuery` + TQL + `modalProps`
   - Form Requests
   - delete via `HandlesModelDeletion`
   - `FlashesRelationSaved` se aparecer em select de outro form
6. **Rotas** em `routes/web.php` no grupo autenticado (prefixo `settings.` / módulo). Nomes: `{recurso}.index|store|update|destroy|bulk-destroy`. **Não** registre `.create`/`.edit` GET se for só overlay.
7. **Página** `resources/js/Pages/.../Index.jsx` + `Partials/XxxForm.jsx`.
8. **Configs JS obrigatórias:**
   - `routeTabs.js` → `routeTabMeta` + item em `sidebarMenu`
   - `entityPresentation.js` → `modalSize` + `modalModes`
   - se lookup: `relation_entities.php` + `entityRelationModals.js`
9. **Permissão** em `TenantRolesSeeder` se for módulo novo com gate.
9.1. **Importação:** registre o cadastro em `App\Support\Import\ImportableEntityRegistry` com a **mesma chave** do `CatalogListExportRegistry` (via spec de IA, destino de webhook ou `RulesEntity`). Com isso a listagem ganha a seção "Importar" no menu "Mais ações" (via `exportConfig.import`; telas sem `exportConfig` passam `importConfig` de `ImportConfigPresenter::config()`). O assistente (`Components/Import/ImportWizard`) usa as regras do FormRequest, o service da tela e as colunas comentadas da tabela: não crie importador próprio por tela. O arquivo sobe direto ao bucket temporário e é processado na fila (`ProcessImportRunJob`), nunca no HTTP.
10. **Teste Pest** Feature: index, store, update, destroy, `_modal=edit` devolve o registro certo.
11. `sail test` no arquivo + `sail npm run build` se JS mudou + validar no browser.

### Checklist — documento comercial / operação / financeiro

Além do acima: **não** crie tabela. Filtre `CommercialDocument::query()->where('type', …)` (ou STI de movimento / `financial_titles.type`). Overlay `show-*` específico. Cancelamento em vez de delete quando houver efeito financeiro/operacional. Eventos realtime no **service**. Máquina de estado no service, não no React.

### Ações da tela no copiloto (automático)

O copiloto de cada tela **executa** as ações que a tela oferece (criar, mudar situação, faturar, converter, reagendar...), sempre por um cartão de confirmação. Ele não tem lista fixa de ações: o motor `app/Ai/Support/ScreenActions/` descobre em tempo real as rotas da tela e o agente usa três tools genéricas (`DescribeScreenActionTool`, `LookupRecordsTool`, `ExecuteScreenActionTool`). Uma ação nova aparece no copiloto **sem tocar em código de IA**, desde que:

1. tenha **rota nomeada não-GET** no prefixo da tela (`operation.sales.store`), no prefixo pai (`stock.transfer` para `stock.transfers.index`) ou num prefixo compartilhado de `config/ai_assistant.php` → `screen_actions.shared_prefixes`, com no máximo um parâmetro de registro (route model binding);
2. valide com **FormRequest** (nunca `$request->validate()` inline): `rules()` vira o schema que o agente lê, `attributes()` vira o rótulo do cartão e as regras `exists:`/`Rule::exists` viram campos que o agente resolve por nome. Comentário de coluna vira descrição do campo;
3. tenha **permissão no mapa** (`permissions:build-route-map`): o catálogo esconde do copiloto o que o perfil do usuário não pode fazer;
4. devolva o resultado como a tela faz (flash `success`/`error`, `ValidationException`, exceção de domínio no service): a mensagem chega igual ao usuário.

A execução passa pela própria rota (middleware, FormRequest, controller, service, eventos). Antes do cartão, o motor valida o payload e faz um **ensaio** dentro de transação desfeita, então erro de regra do service volta ao agente sem cartão. Ajustes ficam em `config/ai_assistant.php` → `screen_actions`: `exclude` (exportação, lote, anexos), `irreversible` (aviso reforçado no cartão), `no_dry_run` (efeito externo, como emissão fiscal) e `record_state` (de onde vêm as transições disponíveis do registro). Ação que exige upload de arquivo fica fora automaticamente.

**Não** crie tool de IA por ação nem descreva campos no prompt do agente. Se o copiloto não enxerga uma ação, o que falta é rota, FormRequest ou permissão na tela. Medir com o modelo real: `artisan ai:eval-copilots --group=<grupo>` (consome créditos).

### Log de uso de IA (tokens, custo e origem)

Toda chamada a provedor de IA é gravada em `ai_usage_events` (banco central) pelo ouvinte `App\Listeners\Ai\RecordAiUsage`, que escuta os eventos do SDK (`AgentPrompted`, `AgentStreamed`, `AgentFailed`, embeddings, transcrição, voz, imagem). Os textos de entrada e saída ficam em `ai_usage_payloads`, que só usuários master veem e que é apagada depois de `ai_usage.payload_retention_days` (180 dias). Tokens e custos nunca expiram. O custo sai de `ai_model_pricings` (preço versionado por vigência e faixa de contexto) e é convertido para reais pela PTAX do dia (`exchange_rates`, comando `exchange-rates:sync`). As contas usam decimal exato, nunca float.

Regras para quem cria um ponto novo que chama IA:

1. **Declare a origem**: envolva a chamada em `AiUsageContext::scope(['source' => AiUsageSource::X, 'screen_key' => ..., ...], fn () => ...)`. O teste `tests/Unit/Ai/AiUsageOriginConventionTest.php` falha quando um arquivo chama o modelo sem declarar a origem. Função nova = case novo em `App\Enums\AiUsageSource`.
2. **Não grave consumo na mão** quando a chamada passa pelo SDK: o ouvinte já grava, e gravar de novo conta em dobro. Só chamada HTTP direta, fora do SDK (ex.: `ElevenLabsTimedSpeech`), usa `AiUsageRecorder::record()`.
3. **Modelo novo precisa de preço**: cadastre em Plataforma → Uso de IA → Tabela de preços (ou no `AiModelPricingSeeder`). Sem preço, a chamada fica com `pricing_missing` e custo nulo; depois de cadastrar, rode `ai-usage:reprice`.
4. Limite mensal e futura franquia de tokens usam `AiUsageReportService::tenantMonthTotals()`. Não crie outra tabela de consumo.

---

## 9. Catálogo de rotas (Ziggy) e URLs

Prefixos reais (path). Nomes = Ziggy. Listagens = aba; `create/edit/show` = modal (exceto tickets.show e studios).

### Início e cadastros

| Nome Ziggy | Path | Aba |
|------------|------|-----|
| `cockpit.index` | `/cockpit` | Cockpit (não fechável) |
| `partners.index` | `/partners` | Parceiros |
| `partners.leads.index` … `partners.representatives.index` | `/partners/{segment}` | por papel |
| `products.index` | `/products` | Produtos |
| `services.index` | `/services` | Serviços (`products.is_service`) |
| `branches.index` | `/branches` | Filiais |
| `settings.warehouses.index` | `/settings/warehouses` | Depósitos |

### Comercial e operação

| Nome | Path | Entidade real |
|------|------|----------------|
| `commercial.quotations.index` | `/commercial/quotations` | `type=quotation` |
| `commercial.rentals.index` | `/commercial/rentals` | `type=rental` |
| `commercial.documents.index` | `/commercial/documents` | documentos (alias; aba = locações) |
| `operation.sales.index` | `/operation/sales` | `type=sale` |
| `operation.returns.index` | `/operation/returns` | `type=sale_return` |
| `operation.purchases.index` | `/operation/purchases` | `type=purchase_order` |
| `operation.purchase-quotes.index` | `/operation/purchase-quotes` | `type=purchase_quote` |
| `operation.service-orders.index` | `/operation/service-orders` | `type=service_order` |
| `operation.tickets.index` | `/operation/tickets` | `type=ticket` |
| `operation.tickets.show` | `/operation/tickets/{id}` | detalhe chamado |
| `operation.shipments.index` | `/operation/shipments` | movimento `shipment` |
| `operation.rental-returns.index` | `/operation/rental-returns` | movimento `return` |
| `operation.inspections.index` | `/operation/inspections` | `inspections` |
| `operation.commitments.index` | `/operation/commitments` | `operational_commitments` (read-only) |
| `availability.index` | `/availability` | consulta |
| `stock.index` | `/stock` | saldos |
| `stock.movements.index` | `/stock/movements` | ledger |
| `platform.pdv.index` | `/platform/pdv` | PDV |
| `platform.pdv.terminal` | `/platform/pdv/terminal` | terminal |

### Financeiro e fiscal

| Nome | Path |
|------|------|
| `financial.titles.receivable` | `/financial/titles/receivable` |
| `financial.titles.payable` | `/financial/titles/payable` |
| `financial.settlements.index` | `/financial/settlements` |
| `financial.cash-flow.index` | `/financial/cash-flow` |
| `financial.reports.dre` | `/financial/reports/dre` |
| `financial.boletos.index` | `/financial/boletos` |
| `fiscal.documents.index` | `/fiscal/documents` |
| `fiscal.billing.index` | `/fiscal/billing` |
| `fiscal.contracts.index` | `/fiscal/contracts` (locações) |
| `fiscal.tax-groups.index` | `/fiscal/tax-groups` |
| `fiscal.simulator.index` | `/fiscal/simulator` |

### Lookups autenticados (não axios)

`/api/lookup/cep/{cep}`, `/cnpj/{cnpj}`, `/ncm/{code}`, `/partners/by-document/{document}`, `/partners/{id}/addresses`, `/{entity}` search. Modal de relação: `/relation-modal/{entity}`.

Lista completa: `routes/web.php`. Ao adicionar rota, atualize `routeTabMeta` no mesmo PR.

---

## 10. Frontend — arquivos que o agente deve tocar juntos

| Arquivo | Papel |
|---------|--------|
| `resources/js/config/routeTabs.js` | Abas + sidebar |
| `resources/js/config/routePresentation.js` | O que é modal vs workspace |
| `resources/js/config/entityPresentation.js` | Tamanho/modos do overlay |
| `resources/js/config/entityRelationModals.js` | Overlay a partir de select |
| `resources/js/config/partnerRoles.js` | Papéis = menu parceiros |
| `resources/js/config/constants.js` | Labels/tons de status |
| `resources/js/config/icons.js` | Ícones de ação (`ICONS.create` etc.) |
| `resources/js/Components/ModuleListPage.jsx` | Listagem padrão (tabela + Kanban) |
| `resources/js/Components/Kanban/KanbanBoard.jsx` | Board visual por situação |
| `app/Support/Http/KanbanListBuilder.php` | Agrupamento server-side do Kanban |
| `resources/js/Components/ListModalOverlay.jsx` | Overlay create/edit/show |
| `resources/js/hooks/useWorkspaceModal.js` | Estado do modal + reloads |
| `resources/js/hooks/useListQuery.js` | Sort/página/`per_page` |
| `resources/js/hooks/useTenantChannel.js` | Realtime tenant-scoped |
| `resources/js/hooks/useKanbanRealtime.js` | Realtime patch local do Kanban |
| `resources/js/utils/applyKanbanRecordUpdate.js` | Move/merge/insert de cards |
| `app/Support/Realtime/ListRecordBroadcaster.php` | Broadcast de listagens Kanban |
| `app/Observers/ListRecordObserver.php` | Observer de create/update/delete |
| `resources/js/Components/Form/*` | `FormField`, `FormGrid`, `Select`, `SearchSelect`, `EntityRelationField`, `CurrencyInput` |
| `resources/js/utils/money.js` / `datetime.js` | Formatação pt-BR |

**Não** duplique `AppShell` na página se `ModuleListPage` já envolve. Páginas autenticadas “soltas” ainda usam `<AppShell header={...}>`.

Tema: `ThemeProvider`. Confirmação global: `ConfirmProvider`. Print: `PrintPreviewProvider`.

### Tour guiado contextual

- **Trilho:** `HelpRail` em `WorkspaceTabPageHost` (aba ativa) — botão **Tour desta tela** + tutorial em vídeo quando existir (`resources/js/tours/videos.js`).
- **Motor:** Driver.js em `resources/js/tours/engine.js`; visual em `resources/css/tour.css` (classe `gestaohub-tour`).
- **Registry:** `resources/js/tours/registry.js` — chave `rota::superficie` (`list`, `create`, `edit`, `show`, `confirm`). Fallback automático para listagens e overlays padrão; extras em `screens` / `LIST_EXTRAS`.
- **Âncoras:** reutilize `data-tour="tour-*"` dos shells (`ListPageHeader`, `DataTable`, modais). Overlays: `data-tour-surface="overlay"` + `data-tour-overlay="{tipo}"` via `ListModalOverlay` / `FormModalLayout` / `CompactFormModal`. Tipos custom de modal (`show-title`, `rental`, `studio`, etc.) são normalizados por `resolveTourOverlayKind()` em `tours/context.js` — sempre `create`, `edit` ou `show`.
- **Campos obrigatórios (create/edit/show):** tours dinâmicos em `buildRequiredFieldsTour.js` — um passo por campo em `requiredFieldMeta` (backend: `FormRequiredFieldService::resolvedMeta()`), com textos de negócio em `resources/js/tours/fieldHelp/`. Âncoras de campo: `data-tour-field="{key}"` no `FormField` (`htmlFor` = key do catálogo). Troca de aba automática via `onBeforeHighlight` + `[data-tab-id]`. Fallback genérico (`formModalTour` / `showModalTour`) quando não há catálogo (lookups, documentos comerciais).
- **Nova rota:** registrar em `routeTabMeta` +, se necessário, intro/extras no registry no mesmo PR. Lookups settings: prefixo `settings.*` detectado em `context.js`.

---

## 11. TQL (filtros campo a campo)

Backend: `SimpleFieldQlService` + schema `SimpleFieldQlSchema::build($fields)`. Campos em `app/Support/Tql/{Entidade}TqlFields.php` (`definitions()`, `labels()`). Aplicar com `AppliesEntityListFilters` (search LIKE + TQL seguro).

Frontend: `tqlSchema` + `fieldLabels` nas props; `ListPageHeader` / `FilterBuilder`. Partial reload: incluir `tqlSchema` e `fieldLabels` no `only` da listagem quando mutarem (campos extras).

Campos extras injetados via `CustomFieldService::injectTqlFields`.

---

## 12. Permissões, share Inertia, realtime

Share (`HandleInertiaRequests`): `auth.user`, `auth.permissions` (array de names), `realtime.{enabled,tenantId}`, `statusCatalogs`, `construtorMenu`.

Permissões atuais (seed): `partners.*`, `products.*`, `branches.manage`, `fiscal.*.manage`, `stock.*`, `construtor.*`, `tickets.*`, `settings.print_layouts.manage`, `pdv.*`. **Ao criar módulo com gate, adicione a string no seeder e nos roles.** Frontend: `auth.permissions.includes('…')`.

Realtime: canais `tenant.{tenantId}.{escopo}` — ver regra `.cursor/rules/realtime-soketi.mdc`. Autorizar em `routes/channels.php` com `tenancy()->initialized` e `tenant('id')`. Eventos a partir de Services. Testes: `BROADCAST_CONNECTION=log` ou `null`.

---

## 13. Testes

- Feature: `tests/Feature/` — `actingAsTenantUser()` / `withTenant()` (`tests/Helpers/TenantHelpers.php`)
- Unit: `tests/Unit/` — `LightTestCase` (sem app pesada quando possível)
- `withoutVite()` já no `Pest.php`
- Cobrir: happy path HTTP + `_modal` props + 1 bloqueio de exclusão/cancelamento
- Comando: `./vendor/bin/sail artisan test tests/Feature/MeuArquivo.php`
- JS alterado: `./vendor/bin/sail npm run build`
- Pint: `./vendor/bin/sail exec laravel.test vendor/bin/pint`

Não declare entrega sem teste da área + fluxo no browser (`http://localhost`).

---

## 14. Anti-padrões (checklist mental)

| Não | Sim |
|-----|-----|
| Tabela `quotations` / `sales` / `tickets` | `commercial_documents.type` |
| Tabela `shipments` física | `operational_movements` + STI |
| `accounts_payable` separado | `financial_titles.type=payable` |
| Página Create que vira aba | Overlay `_modal` na lista |
| `<Link>` no sidebar para módulo | `openTab({ route })` |
| axios na tela Inertia | `router` / `useForm` |
| Lógica no controller | Service + Form Request |
| Tool de IA por ação de tela / campos no prompt | Rota + FormRequest + permissão (copiloto descobre sozinho) |
| `window.confirm` | `useConfirm()` |
| Polling de KPI | canal Soketi |
| Apagar título/baixa com efeito | cancelar / estornar (registro permanece) |
| Disponibilidade “misturada” num número só | distinguir confirmada / projetada / risco |
| Migration tenant sem `->comment()` | `ColumnCommentBuilder` |
| Modal de edit com dados do registro anterior | `modalRecordReady` + `_record` |

---

## 15. Referência rápida — código âncora

Ao implementar, **abra e copie o vizinho**, não um ERP genérico:

| Tipo de tela | Copiar |
|--------------|--------|
| Lookup (nome, ativo) | `Settings/Lookup/Index.jsx` + `ContactTypeController` |
| Cadastro auxiliar com form próprio | `Settings/PaymentMethods` |
| Listagem + overlay show/edit rico | `Financial/Titles/Index.jsx` |
| Documento comercial | `Commercial/Rentals/Index.jsx` + `CommercialDocumentController` |
| Movimento operacional | `Operation/Shipments` |
| **Picker → Summary** (devolução, retorno locação) | `Operation/Returns/Partials/SaleReturnCreateForm` + `Components/Form/ContextSearchPicker` |
| Chamado | `Operation/Tickets` (lista overlay + show fullscreen) |
| Relacionados no cadastro | `RelatedRecordTabRegistry` + `InteractsWithRelatedRecordTabs` |

Domínio e RF: [02 glossário](02-glossario-do-dominio.md), [04 regras](04-regras-de-negocio.md), [05 estados](05-estados-e-transicoes.md), [07 mapa de telas](07-mapa-de-telas.md).

---

## 16. Padrão Picker → Summary (contexto antes do formulário)

Use quando o usuário precisa **escolher um documento de origem** antes de preencher itens (devolução de venda, retorno de locação, etc.).

1. **Estado inicial:** tela cheia com busca tabular (`ContextSearchPicker` + picker específico, ex. `SaleSearchPicker`, `RentalReturnSearchPicker`).
2. **Após seleção:** ocultar picker; mostrar resumo fixo (`ContextSummaryPanel` ou painel do domínio) + formulário de itens.
3. **Backend:** endpoint `search-*` paginado (TQL + busca) + `lookup-*` por id para hidratar itens returnáveis.
4. **Campos técnicos** (ex.: `shipment_id`) só aparecem quando há ambiguidade (>1 opção).
5. **Modal:** `entityPresentation.modalSize: 'fullscreen'` para pickers.

Referências: [`SaleReturnCreateForm`](../../resources/js/Pages/Operation/Returns/Partials/SaleReturnCreateForm.jsx), [`RentalReturnCreateForm`](../../resources/js/Pages/Operation/RentalReturns/Partials/RentalReturnCreateForm.jsx).

---

## 17. Governança UX Senior (forms e listagens)

> O usuário não deveria precisar entender como o ERP funciona. O ERP precisa entender como o usuário trabalha.

Documento vivo de triagem: [`ux-audit-erp-senior.md`](ux-audit-erp-senior.md). **Não marque achado como resolvido** sem browser na rota.

### 17.1 Fluxo por tela (antes de codar)

1. **Ordem cronológica** — escreva em uma linha a sequência em que o usuário decide as coisas no mundo real (ex.: venda = filial → cliente → vendedor → itens → pagamento → entrega → observações). Campos e seções seguem essa ordem, de cima para baixo, sem voltar. Campo que filtra outro vem antes (filial → depósito, cliente → endereço de entrega, tabela → preços)
2. **Tarefa** — qual objetivo do usuário nesta rota? (ex.: “registrar locação”, não “preencher commercial_document”)
3. **Mínimo** — quais campos são *necessários* para concluir a tarefa corretamente?
4. **Inferir** — o que o sistema já sabe? (última filial/depósito usados, filial principal, status draft, emissão = hoje, tabela padrão)
5. **Agrupar** — contexto (filial, depósito, tabela) vai na `FormContextBar`; o que vem *depois* na cronologia vai em `FormDetailSection` com nome de negócio. Mesmo layout no create e no edit
6. **Picker** — se a ação depende de um documento origem, usar §16 (0 campos até seleção)
7. **Listagem** — **um** mecanismo de filtro rápido (cards com valor/contagem **ou** chips, nunca os dois)

### 17.2 Contexto → Essencial → Seções de detalhe

Referências: [`CommercialDocumentForm`](../../resources/js/Pages/Commercial/Partials/CommercialDocumentForm.jsx), [`RentalQuickForm`](../../resources/js/Pages/Commercial/Documents/Partials/RentalQuickForm.jsx), [`FormContextBar`](../../resources/js/Components/Form/FormContextBar.jsx), [`FormDetailSection`](../../resources/js/Components/Form/FormDetailSection.jsx), [`formSummary`](../../resources/js/utils/formSummary.js), [`useEssentialCreateMode`](../../resources/js/hooks/useEssentialCreateMode.js).

| Camada | Componente | Comportamento (create **e** edit) |
|--------|------------|-----------------------------------|
| **1. Contexto** | `FormContextBar` (chips no topo) | Filial, depósito, tabela de preço — a 1ª decisão. Sempre visível; chip some quando há uma única opção (`hasChoice`); fica vermelho e abre sozinho se tiver erro. Lembra a última escolha por tenant (`rememberContext`/`readRememberedContext`) |
| **2. Essencial** | `FormSection` normal | Obrigatórios + decisões iniciais da tarefa, na ordem cronológica (ex.: cliente → vendedor → período). Meta **≤ 6 campos** no 1º paint |
| **3. Detalhe** | `FormDetailSection` | Seções recolhidas com **nome de negócio** (Pagamento, Entrega, Classificação, Observações…), na ordem cronológica. Cabeçalho mostra **resumo dos valores** (`summarizeFields`) ou “Opcional”; abre sozinha se houver erro em `fields`; lembra aberta/fechada (`persistKey`) |

Regras:

- **Ordem cronológica primeiro**: um campo decidido cedo no fluxo (ex.: vendedor na venda) fica no essencial, na sua posição, mesmo sendo opcional
- **Proibido** o rótulo genérico “Modo avançado” (ou “Avançado”, “Cadastro completo”). Toda seção recolhida tem nome do assunto
- **Proibido** campo de contexto (filial, depósito, tabela) dentro de seção recolhida — vai na `FormContextBar`
- **Proibido** `required` dentro de `FormDetailSection`. Campo obrigatório pelo tenant numa seção → `defaultOpen` quando exigido, ou mover ao essencial
- Create e edit usam **a mesma árvore**; no edit os resumos já vêm preenchidos
- Copy da seção essencial deve dizer o que vem depois (ex.: “Pagamento, entrega e canal vêm depois dos itens.”)
- Nenhuma seção com só 1 campo, salvo campo grande (observações, endereço)

### 17.3 Padrão listagem — filtro e ação

| Copiar | Quando |
|--------|--------|
| [`Financial/Titles/Index.jsx`](../../resources/js/Pages/Financial/Titles/Index.jsx) + `FinancialTitleSummaryCards` | Listas financeiras com totais por situação |
| [`Commercial/Rentals/Index.jsx`](../../resources/js/Pages/Commercial/Rentals/Index.jsx) | Documentos com chips de status + valor |
| [`Settings/Warehouses`](../../resources/js/Pages/Settings/Warehouses/Index.jsx) | CRUD enxuto (referência create) |

Proibido: segunda fileira de presets que repete cards/chips existentes.

### 17.4 Ondas de rollout (sistema inteiro)

Uma **frente por PR**; reteste browser mínimo (list + Novo + 1 show).

| Onda | Frente | Forms / telas | Meta |
|------|--------|---------------|------|
| **UX-W1** | F1 Parceiros | `PartnerForm` por papel | Create e edição: Nome + CPF/CNPJ + contato; endereço principal na 1ª aba; resto em seções de detalhe nomeadas (Endereço, Contato adicional, Documentos, Classificação); endereços extras na aba Endereços |
| **UX-W2** | F1 Produto / filial | `ProductForm`, `Branches/Index` | Identificação + 1 toggle; resto abas/colapsado |
| **UX-W3** | F2 Documentos | `CommercialDocumentForm` (venda, orçamento, O.S.) | Mesmo padrão locação |
| **UX-W4** | F3 Operação | Compras, envio, O.S. overlay | Picker onde há origem; create enxuto |
| **UX-W5** | F5 Financeiro | Títulos, baixas, boletos | Manter CR como referência; CP igual CR |
| **UX-W6** | F4 + F6 | Fiscal tools, settings aux, plataforma | Só polish onde atrito ≥2 |

Atualizar matriz em [`ux-audit-erp-senior.md`](ux-audit-erp-senior.md) (colunas Campos 1º paint, Impl).

### 17.5 Definition of Done (por tela)

- [ ] Browser: list + Novo + show/edit (triagem mínima)
- [ ] Campos 1º paint do **create** contados e ≤ meta da onda (ou justificativa no doc)
- [ ] Nenhum controle duplicado (filtro, salvar, ação primária)
- [ ] Teste Pest de fumaça quando houver padrão estrutural (ex.: `UxSeniorPlanTest`)
- [ ] `sail npm run build` se alterou `resources/js`

### 17.6 Anti-padrões (não é UX Senior)

- Organizar 25 campos sem remover/ocultar/decidir por que existem
- Fix de label/copy sem olhar o fluxo completo
- Marcar ✅ no catálogo sem evidência browser
- Adicionar preset/chip quando já existe summary card
- Nova página Create Inertia (§7 — overlay na lista)
