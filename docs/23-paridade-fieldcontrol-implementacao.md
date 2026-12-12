# Paridade Field Control — funcional (Gestão Hub)

Rastreabilidade da onda **F10–F15** e critério de **paridade de funcionalidades** com o Field Control (FC). O recovery em `/home/junior/fieldcontrol-recovery` serve só para **descobrir o que o FC permite fazer** (inventário); **não** define stack, linguagem, nomes de API, GraphQL vs REST, SQLite vs AsyncStorage, nem cópia de código.

## Princípio (o que é “paridade”)

| É paridade | Não é paridade |
|------------|----------------|
| O técnico/despachante **consegue realizar a mesma tarefa de negócio** (agenda, executar OS, consumir estoque, instalar equipamento, reembolso, etc.) | Mesmo número de mutations GraphQL, mesmas rotas `/save-order`, mesmo schema SQLite mobile |
| Comportamento aceitável offline/online **equivalente em resultado** (dados chegam ao tenant, fila reconcilia) | Mesmo mecanismo offline (Capacitor SQLite, fila dupla FC) |
| Web operação (painel, mapa, histórico, políticas) cobre **as mesmas decisões operacionais** | Mesmos 52 estados `ui-router` ou mesmos módulos Angular |
| UX Gestão Hub (abas workspace, modais, Inertia) conforme [`17-guia-implementacao-agentes.md`](17-guia-implementacao-agentes.md) | Pixel-perfect ou clone de telas FC |

**Definição de pronto (DoD) por capacidade:** descrever em linguagem de usuário → implementar no modelo unificado GH (`docs/18-field-service.md`) → teste Feature (happy path) + checklist manual do fluxo → marcar na matriz FUNC-* abaixo.

**Fontes de requisito (ordem):** produto/domínio GH (`docs/`, RF/RN) → inventário FC recovery (complementar) → **não** usar docs 21/22 como especificação normativa.

**Auvo Mobile:** paridade FC **não implica** paridade Auvo Service mobile. Matriz separada: [`24-auvo-mobile-paridade.md`](24-auvo-mobile-paridade.md) (AUVO-M001–M042, backlog FLDAUVO-H1).

## Matriz FUNC — capacidades (referência FC → GH)

Legenda: **OK** entregue; **Parcial** fluxo incompleto; **Gap** ausente.

### App técnico (campo)

| FUNC | Capacidade (usuário) | GH |
|------|----------------------|-----|
| FUNC-M01 | Ver agenda / visitas do dia, reordenar, otimizar rota | OK |
| FUNC-M02 | Executar visita: transições, check-in, GPS | OK |
| FUNC-M03 | Formulários, fotos/anexos, comentários, assinatura | OK |
| FUNC-M04 | Pendências e despesas na visita | OK |
| FUNC-M05 | Hub ordem de serviço: produtos, serviços, materiais | OK |
| FUNC-M06 | Instalar/vincular equipamento por tag/serial na visita | OK |
| FUNC-M07 | Consumir peças da mochila / estoque técnico na OS | OK |
| FUNC-M08 | Reembolsos (lista + lançamento) | OK |
| FUNC-M09 | Orçamentos a partir do campo | OK |
| FUNC-M10 | Chamados abertos (consulta) | OK |
| FUNC-M11 | Frota / veículos (consulta) | OK |
| FUNC-M12 | Criar cliente no campo (política tenant) | OK |
| FUNC-M13 | Menu pending-tasks / tarefas pendentes FC | OK |
| FUNC-M14 | Part units / peças serializadas, garantias, múltiplas assinaturas OS | OK |
| FUNC-M15 | Pedidos de estoque (request/deliver) como no FC | OK |
| FUNC-M16 | Offline: trabalhar sem rede e sincronizar depois | OK |
| FUNC-M17 | Barcode, geo em background, vídeo/watermark anexo | OK |

### Web operação

| FUNC | Capacidade | GH |
|------|------------|-----|
| FUNC-W01 | Despacho / calendário / visitas | OK |
| FUNC-W02 | Painel controle (lista, mapa, gantt, principal) | OK |
| FUNC-W03 | Histórico de rotas / GPS | OK |
| FUNC-W04 | Política celular (o que o app mobile pode) | OK |
| FUNC-W05 | Avaliação pública pós-visita | OK |
| FUNC-W06 | Planos de atividade / rating avançado FC | OK |

### Fora de escopo (paridade funcional)

Integrações contábeis/ERP de terceiros (Omie, Conta Azul, ~92 módulos web FC).

---

## Inventário recovery (só descoberta, não DoD)

| ID | Uso |
|----|-----|
| FC-WEB-* | Lista de áreas web FC para não esquecer capacidade |
| FC-SQL-* | Dados que o app FC guarda offline (mapear para entidades GH) |
| FC-MOB-GQL-* | Atalho para achar fluxos mobile no bundle JS |

## GAP técnico → entrega já feita (rastreio código)

| GAP | Entrega GH |
|-----|------------|
| GAP-001..004 | Sync pull/push v2, uploads |
| GAP-005..012 | O.S. mobile + linhas + sync `order_line` |
| GAP-014 | Reembolsos |
| GAP-018 | Geofence events |
| GAP-020..022 | Painel controle, histórico rota, cota VRP |
| GAP-023..025 | Activity plans (flag), rating visita |
| GAP-026 | `FieldMobilePolicy`, Settings cellphone |
| GAP-027+ | Storage, quotations, equipments, vehicles, customers, tickets (API + telas menu) |

## Implementação (links)

- Sync: [`FieldSyncPullService`](../app/Services/Field/FieldSyncPullService.php) (+ `pendings`, `storage_requests`), [`FieldSyncPushService`](../app/Services/Field/FieldSyncPushService.php)
- O.S. mobile: [`FieldMobileOrderLineService`](../app/Services/Field/FieldMobileOrderLineService.php), [`ServiceOrderScreen`](../apps/field-technician/src/screens/ServiceOrderScreen.tsx) (materiais, equipamentos, part units, garantias, assinaturas múltiplas)
- Novos fluxos: [`FieldMobilePendingTasksApiController`](../app/Http/Controllers/Api/V1/Field/FieldMobilePendingTasksApiController.php), [`FieldMobileStorageRequestApiController`](../app/Http/Controllers/Api/V1/Field/FieldMobileStorageRequestApiController.php), [`FieldVisitSignatureApiController`](../app/Http/Controllers/Api/V1/Field/FieldVisitSignatureApiController.php), [`FieldPhotoWatermarkService`](../app/Services/Field/FieldPhotoWatermarkService.php)
- Telas app: [`PendingTasksScreen`](../apps/field-technician/src/screens/PendingTasksScreen.tsx), [`StorageRequestsScreen`](../apps/field-technician/src/screens/StorageRequestsScreen.tsx)
- Web: [`Field/ControlPanel`](../resources/js/Pages/Field/ControlPanel/Index.jsx) (mapa+gantt), [`Field/Routes/History`](../resources/js/Pages/Field/Routes/History.jsx) (mapa GPS), [`Field/Settings/Cellphone`](../resources/js/Pages/Field/Settings/Cellphone.jsx), [`Field/Public/VisitRating`](../resources/js/Pages/Field/Public/VisitRating.jsx), link planos [`field.recurrences`](../routes/web.php)
- FUNC-M17: GPS background ([`gpsBackground.ts`](../apps/field-technician/gpsBackground.ts)), watermark em upload, anexos vídeo (até 50MB), leitura equipamento por tag/serial (equivalente funcional ao barcode)

## Testes

- [`FieldSyncV2Test.php`](../tests/Feature/Field/FieldSyncV2Test.php)
- [`FieldMobileParityTest.php`](../tests/Feature/Field/FieldMobileParityTest.php) — smoke de **endpoints**; paridade real validada pelos fluxos FUNC-* (manual + Feature por capacidade).

## Checklist QA manual (P0 funcional)

1. Técnico vê visitas offline após pull e executa transição online/offline  
2. Adiciona material na O.S. e vê linha na web  
3. Instala equipamento por tag na visita e aparece no cadastro de ativos/OS  
4. Consome mochila na visita e saldo reduz  
5. Lança reembolso e lista no menu Reembolsos  
6. Despachante usa painel + histórico GPS  
7. Admin altera política celular; técnico respeita flags  
8. Cliente avalia visita pelo link público  
