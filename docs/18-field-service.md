# Field Service (serviços de campo)

Módulo incremental sobre o núcleo Gestão Hub, **sem tabelas paralelas** onde o STI já resolve: **O.S.** (`commercial_documents.type=service_order`), **visitas** (`field_visits` filhas da OS), **situações** (`status_definitions` + `EntityType`), chamados (`type=ticket`), parceiros, produtos/serviços, depósitos, ativos (`assets`) e SLA (`sla_policies`).

## UX e visual (obrigatório)

Seguir [`17-guia-implementacao-agentes.md`](17-guia-implementacao-agentes.md) e telas âncora (`Operation/ServiceOrders`, `Operation/Tickets`, `Settings/*`). O documento Field Control define **funcionalidade**, não layout. Cores de situação vêm de **Configurações › Situações** (`status_definitions`), não de paleta paralela.

## Entidades novas vs reuso

| Conceito RF | Persistência Gestão Hub |
|-------------|---------------------|
| OS | `commercial_documents` `service_order` + situações `EntityType::ServiceOrder` |
| Visita / atividade | `field_visits` + situações `EntityType::FieldVisit` |
| Pendência | `field_pendings` + `EntityType::FieldPending` |
| Cliente / endereço | `partners` + `partner_addresses` (+ lat/lng) |
| Equipamento cliente | `assets` / `products.equipments` (módulo equipamentos) |
| Depósito / estoque | `warehouses`, `stock_*` |
| SLA | `sla_policies` (estender para despacho Field) |
| Técnico de campo | `field_technicians` (extensão de `partners` funcionário); cadastro em **Parceiros → Funcionários**, aba *Técnico de campo* |
| Tipo de atividade | `field_activity_types` |
| Catálogo mochila (materiais de campo) | `products.field_catalog` (redirect `field.catalog.index` → produtos com TQL); requisição de material via **compras/cotações** do ERP |
| Veículos / frota operacional | `assets.is_company_owned` + `field_fleet_enabled` (redirect `field.vehicles.index` → equipamentos TQL); checkout em `field_vehicle_checkouts.asset_id` |
| Módulos contratáveis | `tenant_settings` `field.modules.*` via `FieldModuleRegistry` |

**Listagens Field (Inertia):** telas CRUD usam `ModuleListPage` + `BuildsFieldListPage` + classes `App\Support\Tql\Field*TqlFields` (busca, TQL e colunas persistidas por `listStorageKey`), no mesmo padrão de `Fiscal/ServiceActivities`.

## Limites

Ver `App\Support\Field\FieldLimits` (20 visitas/OS, 10 secundários, 300 m check-in, etc.).

## Superfícies

- **Cockpit** (`/cockpit`, aba **Campo**): KPIs de visitas (hoje, atrasadas, execução, SLA, concluídas) com drill-down para `/field/visits` via presets (`today`, `overdue`, `active`, etc.). A aba só aparece se `tenants.field_max_technician_licenses` for `null` ou `> 0`.
- Painel Inertia (rotas `field.*`)
- API Sanctum `/api/v1/field/*`
- Apps RN: `apps/field-technician`, `apps/field-manager`
- Portais públicos: `field.public.*` (fase F5)

## Decisões de produto (doc RF §36.2)

Central de Pendências, despesas, equipes, templates e limites por plano — ver plano de ondas F0–F9.

Rastreabilidade RF ↔ código: [`19-field-rastreabilidade.md`](19-field-rastreabilidade.md).

**Demo:** após seed do tenant `demo`, `DemoFieldVolumeSeeder` cria tipos de atividade, colaboradores de campo e visitas (incluídas no `DemoConstructionRentalSeeder`).

**RBAC:** ao alterar rotas nomeadas, rodar `php artisan permissions:build-route-map` e commitar `app/Authorization/generated/route_permissions.php`. O CI executa `permissions:build-route-map --check`. O gerador emite array curto compatível com Pint; `pint.json` exclui `app/Authorization/generated`.

**Schema (IA):** tabelas Field estão no manifesto `config/schema_comments.php` (domínio `field`). Comentários inline na migration `2026_10_22_120000_create_field_service.php`. Após editar migrations tenant: `./vendor/bin/sail artisan tenants:migrate-fresh --tenants=demo` e `./vendor/bin/sail artisan tenants:seed --tenants=demo` (o `DemoTenantSeeder` reaplica `TenantRolesSeeder` para operador/admin). Validar: `schema:check-comments --tenant=demo --domain=field`.

## Licenças e faturamento master (F8)

| Peça | Onde |
|------|------|
| Teto de licenças | `tenants.field_max_technician_licenses` + sync para `tenant_settings` |
| Snapshot ativo | `field:sync-license-snapshots` (agendado 04:00) |
| Lançamento mensal | Central `field_license_billing_entries`, `field:issue-license-billing` (dia 1, 05:15) |
| Título no tenant | `FieldLicenseBillingFinancialService` |
| NFS-e rascunho / emissão | `FieldLicenseBillingFiscalService` + pipeline `--full` |
| UI master | `platform.field-billing.index` |

Variáveis: `FIELD_LICENSE_UNIT_PRICE`, `FIELD_LICENSE_AUTO_FINANCIAL_TITLE`, `FIELD_LICENSE_AUTO_NFSE`, `FIELD_LICENSE_AUTO_EMIT_NFSE`, `FCM_SERVER_KEY`, `EXPO_ACCESS_TOKEN`.
