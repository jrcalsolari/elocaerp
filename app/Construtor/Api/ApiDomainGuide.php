<?php

namespace App\Construtor\Api;

use App\Enums\CommercialDocumentType;

/**
 * Guia codegen-first: intenção de tela → endpoints REST v1 + campos JSON.
 */
final class ApiDomainGuide
{
    public static function toPrompt(): string
    {
        $commercialTypes = collect(CommercialDocumentType::cases())
            ->map(fn (CommercialDocumentType $type) => sprintf(
                '| %s | `%s` | %s |',
                $type->value,
                $type->value,
                $type->label(),
            ))
            ->implode("\n");

        return <<<GUIDE
## Guia de domínios API v1 — codegen Construtor

**Regra de ouro:** o catálogo API anexo lista **todos** os endpoints em `/api/v1/*`.
Se o path/method está no catálogo → **implemente a tela** com `requestApi`. Não recuse.

Respostas paginadas: `{ "data": [...], "meta": { "total", "current_page", ... } }`.
Métricas: `query: { per_page: 1 }` → `meta.total`. Somas: GET com `per_page: 100` + `reduce` no TSX.

### Parceiros (PartnerResource)
| Intenção | Path |
|----------|------|
| leads | `/api/v1/partners/leads` |
| clientes | `/api/v1/partners/clients` |
| fornecedores | `/api/v1/partners/suppliers` |
| transportadoras | `/api/v1/partners/carriers` |
| funcionários | `/api/v1/partners/employees` |
| representantes | `/api/v1/partners/representatives` |

Colunas: `name`, `document`, `email`, `phone`, `status`, `status_label`, `type_label`.
POST mínimo: `{ "type": "pf", "name": "..." }`. PATCH/DELETE com `{{id}}`.

### Produtos e serviços
- Produtos: `/api/v1/products` (default `is_service=false`) — filtros: `q`, `status` (`active`|`inactive`, **string** — não boolean), `category_id`
- Serviços: `/api/v1/services` (alias — sempre `is_service=true`)
- Campos: `sku`, `name`, `sale_price`, `status`, `status_label`, `control_mode`, `control_mode_label`, `category: { id, name }`, `category_name`
- **Nunca** `price` — use `sale_price`. **Nunca** `stock_quantity` no produto — saldo está em `/api/v1/stock-balances`

### Documentos comerciais (tabela unificada)
- Path: `/api/v1/commercial-documents`
- Filtros: `type`, `status`, `q`, `number`, `issue_date_from`, `issue_date_to`, `per_page`
- Colunas: `number`, `type`, `type_label`, `status`, `status_label`, `total`, `issue_date`, `end_date`

| type (query) | Uso |
|--------------|-----|
{$commercialTypes}

Atalhos dedicados (mesmo dado): `/api/v1/contracts` (= locações), filtre `type` nos demais.

### Títulos financeiros
- `/api/v1/financial-titles` — `type` (`receivable`|`payable`), `status`, `q`, `partner_id`, `due_date_from`, `due_date_to`
- Colunas: `description`, `amount`, `due_date`, `status_label`, `type_label`, `partner_name`, `chart_of_account_name`
- Baixas: `/api/v1/financial-settlements` — POST settle, POST `/{id}/reverse`

### Field Service (visitas de campo)
- Visitas: `GET /api/v1/field/visits` — filtros: `status`, `technician_id`, `scheduled_from`, `scheduled_to`, `per_page`, `q`
- Colunas: `id`, `status`, `status_label`, `technician_name`, `scheduled_at`, `started_at`, `completed_at`
- Relação: `service_order: { id, number, issue_date, status, status_label }` — use `visit.service_order?.id` (visita pode existir sem O.S.)
- Dashboards cruzados O.S. × campo: `GET /api/v1/commercial-documents?type=service_order` **e** `GET /api/v1/field/visits` no mesmo TSX (join por `service_order.id`)
- **Não** confunda com `/api/v1/services` (catálogo de serviços) nem com `vistorias` (`/api/v1/inspections`)

### Estoque e operação
- Saldos: `/api/v1/stock-balances` — `q`, `warehouse_id`, `product_id`
  - Campos: `quantity` (saldo físico), `reserved_quantity`, `available`, `sku`, `product_name`, `warehouse_name`
  - Relação: `product: { id, name, sku }`, `warehouse: { id, name }`
  - **Não existe** `balance` nem `date` — saldo = `quantity`; data = `updated_at`/`created_at`
- Movimentações: `/api/v1/stock-movements` — filtros `product_id`, `warehouse_id`, `type` — POST `/adjust`, POST `/transfer`
  - Campos: `created_at`, `quantity`, `type`, `type_label`, `track`, `track_label`, `product_name`, `warehouse_name`, `sku`
  - Relação: `product: { id, name, sku }`, `warehouse: { id, name }`
  - `type`: `entry` | `exit` | `adjustment` | `transfer_in` | `transfer_out`
- Compromissos/reservas: `/api/v1/operational-commitments`
- Disponibilidade: GET `/api/v1/availability/check`, `/api/v1/availability/calendar`
- Envios: `/api/v1/shipments` | Retornos locação: `/api/v1/rental-returns` | Vistorias: `/api/v1/inspections`
- Bens seriados: `/api/v1/products/{productId}/assets`

### Fiscal e financeiro avançado
- Documentos fiscais: `/api/v1/fiscal-documents` — `type` (nfe, nfse, nfce, nf_purchase, rental_invoice)
- Ciclos faturamento: `/api/v1/billing-cycles`
- Fluxo de caixa: `/api/v1/cash-flow` — `from`, `to`, `financial_account_id`
  - **Antes de codar:** SampleApiEndpointTool neste path — use os `date_fields` / `fields` retornados (não invente `date`)
  - **Proibido** ano fixo no filtro — janela relativa (últimos 12 meses) a partir de `new Date()`
  - Agregue com `groupByPeriod(rows, (r) => r.<campo_data_da_sample>, (r) => r.amount, 'month')`

### UI Metric / Chart (erros clássicos que esvaziam a tela)
- `Metric`: `value={numero}` — **nunca** `value={formatMoney(x)}` (vira "—"); use `format="currency"`
- `Chart` bar/pie **ignora value ≤ 0** — para fluxo de caixa com líquido negativo, use `chartType="line"` ou séries separadas de entradas/saídas com valores positivos
- `amount` da API é **string** — some com `Number(row.amount ?? 0)` ou `groupByPeriod`/`topNWithOthers` (já coerção)
- Títulos: agrupe por `due_date` / `partner_name` / `status_label` — não invente `delay`, `issue_date`, `total` se o recurso não tiver
- Séries temporais: `groupByPeriod` + `Chart` `chartType="line"|"bar"` com `format="currency"`

### Cadastros auxiliares (forms/selects)
- `/api/v1/branches`, `/api/v1/warehouses`, `/api/v1/product-categories`, `/api/v1/product-units`
- `/api/v1/payment-methods`, `/api/v1/chart-of-accounts`, `/api/v1/financial-accounts`, `/api/v1/cost-centers`
- `/api/v1/status-definitions?entity_type=`, `/api/v1/sales-channels`
- `/api/v1/partner-origins`, `/api/v1/partner-classifications`
- `/api/v1/custom-field-definitions?entity_type=`
- Lookups async: `/api/v1/lookups/{entity}?q=` (partners, products, branches, warehouses, clients…)
- CEP/CNPJ/NCM: `/api/v1/brazilian/cep/{cep}`, `/cnpj/{cnpj}`, `/ncm/{code}`

### PDV, usuários, cockpit
- Sessões PDV: `/api/v1/pdv/sessions`
- Vendas balcão: `/api/v1/commercial-documents?type=sale`
- Usuários tenant: `/api/v1/users`
- Métricas cockpit: `/api/v1/cockpit/metrics?tab=geral`, drilldown `/api/v1/cockpit/drilldown/{scope}`

### Tabelas extensão do construtor de telas (persistência própria do tenant)
Quando o pedido exigir cadastro/dado que **não** existe no ERP, crie tabela `ext_*` via `schemaOperationsJson` e consuma com `requestApi`:
- Listagem: `GET /api/v1/ext/{slug}` — query: `q`, `per_page`
- Criar: `POST /api/v1/ext/{slug}` — body com colunas declaradas
- Detalhe: `GET /api/v1/ext/{slug}/{id}`
- Atualizar: `PATCH /api/v1/ext/{slug}/{id}`
- Excluir: `DELETE /api/v1/ext/{slug}/{id}`

Exemplo `schemaOperationsJson`:
```json
[{ "action": "create_table", "slug": "obras", "label": "Obras", "columns": [
  { "name": "name", "type": "string", "required": true, "comment": "Nome da obra" },
  { "name": "partner_id", "type": "uuid", "nullable": true, "fk": "partners.id", "comment": "Cliente" }
]}]
```

**Proibido:** alterar tabelas núcleo do ERP — use `ext_*` para dados extras.

**Quando misturar ERP + ext (qualquer tela):**
1. Identifique a **entidade ERP** (listagem GET no catálogo) e o **metadado ext** (coluna, posição, tag, vínculo…)
2. Modele ext com FK para ERP (`financial_titles.id`, `partners.id`, …) ou para outra ext no mesmo batch
3. No TSX: carregue **ambas** as fontes → join por uuid no cliente → renderize unificado
4. Mutação que altera ext → POST/PATCH/DELETE em `/api/v1/ext/{slug}` → recarregue listas
5. Nunca assuma campos ext na resposta ERP; nunca simule persistência só com `useState`

**Kanban / board com colunas do tenant (padrão ERP + ext):**
- Entidade ERP = cards (ex.: `GET /api/v1/financial-titles?type=receivable`)
- Ext colunas = definição (`name`, `order`) — slugs semânticos escolhidos por você
- Ext placements = FK entidade + FK coluna — mutação ao mover card
- TSX: join no cliente; `KanbanBoard` + `cardActions`; coluna “Sem coluna” para sem placement
- Detalhe do card: `CompactFormModal` + campos `*_label` da API ERP
- Ver playbook §10 — **sempre** `filesJson` + `schemaOperationsJson` juntos

### APIs externas (conexões Construtor)
Proxy backend — credenciais **nunca** no browser:
```tsx
requestApi({
  method: 'GET', // ou POST/PATCH/DELETE conforme allowed_operations
  path: '/api/v1/construtor/connections/{connectionId}/proxy',
  query: { path: '/posts' },
  body: { ... }, // mutações
})
```
- `{connectionId}` = UUID em `externalConnections` do contexto
- `query.path` deve bater em `allowed_operations` da conexão
- Arrays JSON → `normalizeListResponse` de `@/utils/apiV1Client`
- Links: `construtorOpenUrl('https://host-permitido/...')`
- Sem conexão para API externa: implemente a parte ERP e **explique** que falta conexão — não marque `impossible` para o pedido inteiro

### Quando usar impossible=true
**Somente** se o pedido exige alterar tabela núcleo do ERP ou domínio inexistente **e** não modelável como `ext_*` ou via `type`/`is_service`/proxy.
Cadastros extras → `schemaOperationsJson` + `/api/v1/ext/{slug}` — **não** recuse.
Nunca recuse chamados, estoque, serviços ou PDV se os paths acima existem no catálogo.

### Dashboard TSX (exemplo)
```tsx
const [loading, setLoading] = useState(true);
const [rows, setRows] = useState([]);

useEffect(() => {
  (async () => {
    try {
      const res = await requestApi({ method: 'GET', path: '/api/v1/financial-titles', query: { type: 'payable', per_page: 100 } });
      setRows(res.data ?? []);
    } finally {
      setLoading(false);
    }
  })();
}, []);
```

### Erros comuns (SecurityGate rejeita)
- Path inventado fora do catálogo
- `fetch`/`axios`/`route()`/`router.post` — use só `requestApi`
- `<table>`, `<button>`, gráfico caseiro — use kit do ERP
- Chart com `{ name, data: [] }` — use `{ label, value }`
GUIDE;
    }

    /**
     * @return list<string>
     */
    public static function unavailableTopics(): array
    {
        return [];
    }
}
