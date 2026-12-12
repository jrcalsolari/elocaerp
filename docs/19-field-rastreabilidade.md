# Field Service — rastreabilidade RF (§36–37)

Matriz entre requisitos do plano Field Control incremental e implementação Gestão Hub.

| Área RF | Onda | Implementação |
|---------|------|----------------|
| O.S. unificada + visitas | F1 | `commercial_documents` + `field_visits`; aba visitas no show da O.S. |
| Tipos / colaboradores / equipes / habilidades | F1–F2 | Cadastros Field + ausências (`field_absences`) |
| Localização / setores | F2 | lat/lng, geocode, setores/ambientes na aba Endereços do parceiro |
| Formulários dinâmicos | F2 | `field_form_templates` + API submit |
| Config apps mobile | F7 | Tenant settings `field.mobile.*` em **Field › Módulos contratados**; bootstrap `mobile_settings` (raio check-in, checklist, reorder, fora de ordem, **galeria de fotos**); **ordem agenda** (`FieldVisitAgendaOrderService`, `POST mobile/agenda/reorder`, lista por `sequence`); **roteiro técnico** (`POST mobile/agenda/suggest-optimize`, `POST mobile/agenda/apply-optimize`, `GET mobile/route/day` + `FieldDirectionsService` / OSRM `FIELD_OSRM_BASE_URL`); **iniciar fora de ordem** validado na transição |
| Catálogo / mochila | F2–F4 | `products.field_catalog`, depósitos/mochila (`warehouses.is_field_backpack` + `field_technician_id`); cadastro em Configurações › Depósitos; auto ao criar colaborador (`FieldBackpackService`); unicidade uma mochila por técnico; API `/field/me` → `backpack_warehouse_id`; app colaborador menu **Mochila / peças** → `GET /field/mobile/backpack/balances` (saldos catálogo Field) |
| Equipamentos QR | F2 | `field.assets.qr` |
| Despacho + mapa embutido | F3–F6 | Calendário reagendável, LDT, `FieldDispatchMap` (OSM iframe), roteirização |
| Recorrências / PMOC lote | F3–F8 | `field_recurrences`, `field:process-recurrences` (tenant-aware), CSV PMOC |
| SLA Field | F3 | `field_targets`, prazos em visitas, hora útil via `BranchAttendanceCalendar` |
| Portal / tracking / área cliente | F5 | `field_public_links`; **`/public/field/{token}`** + **`/status` JSON** (poll 30s) com mapa OSM e GPS em deslocamento; mobile **`tracking-link`** + **`en-route-share`** |
| GPS + sync offline API | F6–F7 | GPS batch, `sync/pull` + `sync/push` (transição, pendência, despesa, **foto visita**), filtro `mine`, comprovante em `field_expenses.receipt_image`; gestor mapa → `GET mobile/technicians/locations` |
| Expo web colaborador/gestor | F7 / RF-APC-42 | `npm run web:demo` / `web:export:demo`; `App.web` → `AppShell.web`; API localhost + header `X-LocERP-Tenant-Host` (middleware `InitializeDemoTenant`); CORS `localhost:*`; mapa degradado; sem GPS/push no browser |
| App colaborador | F7 | Execução visita em `apps/field-technician/src/screens/VisitDetailScreen.tsx`; Login Sanctum, tabs (atividades/mapa/notificações/menu), design system `field-shared` (**CTAs semânticas** success/warning/danger, **`DayRouteTimeline`**, **`RouteOptimizeSheet`**), bootstrap `/field/mobile/bootstrap` + **`mobile_settings`** (raio check-in, enforce checklist, reorder/fora de ordem), transições mobile válidas, visitas, fila offline + **sync ao reconectar**, **mapa do dia** (`MapTabScreen.native`: polyline + paradas numeradas; **`DayNavigationScreen.native`**: rota in-app + instruções OSRM), feed in-app `/field/mobile/notifications` + push (**`devices/register`** + listener refresh token), `/field/me`, formulários com foto/**assinatura canvas** (`react-native-signature-canvas`), **fotos da visita**, sheet impedimento/conclusão com **checklist** (`completion_checklist` + validação backend `FieldVisitCompletionGuard`), menu pendências/despesas (**ver comprovante** via `GET visits/{id}/expenses`), produtividade/mochila; visita footer **Navegar até o cliente** + transição colorida; visita com resumo de despesas; visita ☰ → **pendência/despesa** com visita pré-vinculada; comprovante despesa respeita **`allow_photo_gallery`** |
| Assinatura visita | F5–F7 | `customer_signature`, API `visits/sign` |
| Licenças colaborador | F8 | Billing central, título no tenant, rascunho NFS-e (`FieldLicenseBillingFiscalService`) |
| Vínculo login app | F7 | `field_technicians.tenant_member_id` no cadastro de colaborador |
| Push mobile (FCM) | F7 | `FieldPushNotificationService` + token em `field_technician_devices` |
| Relatórios / IA | F8–F9 | `campo.*` (alias `os.visitas_campo` → `campo.visitas`), `QueryFieldVisitsTool` |
| Realtime despacho | F3 | Canal `field.dispatch` — listagem visitas + calendário, mapa e linha do tempo |
| Limites §35 | F9 | `FieldLimits` + testes |

| Show visita + transições | F1 | Modal `VisitShowPanel` (não JSON stub) |
| Mochila auto | F4 | `FieldBackpackService` ao criar colaborador |
| Territórios | F2 | `field_territories` + CRUD |
| Dispositivos mobile | F7 | API `devices/register` + `field_technician_devices` |
| Export visitas CSV | F8 | `field.visits.export` |
| Import colaboradores | F8 | Schema + import CSV (`ImportExportController`) |
| Resolver pendência | F4 | `field.pendings.resolve` |

| App gestor mobile | F7 | `field-manager`: tabs resumo/despacho/mapa/alertas/menu (**G6** atalhos calendário/mapa/módulos), cockpit `campo`, calendário `mobile/dispatch/calendar`, KPIs, detalhe visita (SLA/histórico/**execution** com pendências/despesas/**`GET visits/{id}/expenses`** comprovante, fotos/forms, comentários, checklist conclusão), mapa com pins GPS colaboradores, PATCH dispatch + push, optimize/create/lookups |
| App colaborador KPIs | F7 | `meta.summary` + `DispatchSummaryBar` na agenda |

| GPS background app | F7 | `expo-task-manager` + fila AsyncStorage + flush na API |
| Push token mobile | F7 | Registro em `devices/register` (Expo Push ou `EXPO_PUBLIC_DEVICE_PUSH_TOKEN`) |

| Pipeline billing master | F8 | `FieldLicenseBillingPipelineService`, `--full`, UI Título+NFS-e / Emitir |
| Push Expo | F7 | Tokens `ExponentPushToken[…]` via API Expo; FCM legado com `FCM_SERVER_KEY` |

**Fora do escopo código (produção):** certificado A1, homologação SEFAZ/prefeitura, publicação Expo/App Store/Play Store.

Matriz acima cobre o plano Field Gestão Hub F0–F9.

## Paridade Field Control (F10–F15)

| Onda | Código âncora |
|------|----------------|
| F10 | `FieldSyncPullService`, `FieldSyncPushService`, `FieldSyncUploadApiController`, `apps/field-shared/offline/` |
| F11 | `ServiceOrderScreen`, `FieldMobileOrderLineApiController`, push `order_line` |
| F12 | `ReimbursementsScreen`, `FieldMobileReimbursementApiController`, `expense_kind` |
| F13 | `Field/ControlPanel`, `Field/Routes/History`, `FieldRoutingUsageApiController` |
| F14 | `FieldMobilePolicy`, `Field/Settings/Cellphone`, geofence push/table |
| F15 | `FieldVisitRating`, `Field/Public/VisitRating` |

Detalhe: [23-paridade-fieldcontrol-implementacao.md](23-paridade-fieldcontrol-implementacao.md).
