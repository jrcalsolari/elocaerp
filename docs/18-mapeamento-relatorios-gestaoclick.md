# Mapeamento de relatórios GestãoClick → Gestão Hub

Documento de paridade de **dados** (RF-ERP-18 / RF-GC-25). Visual Gestão Hub (overlay, TQL, workspace).

## Arquitetura Gestão Hub

| Componente | Caminho |
|------------|---------|
| Catálogo (71 ids no hub + atalhos DRE/fluxo) | `app/Reports/ReportCatalog.php` |
| Runner | `app/Reports/ReportRunner.php` |
| Engines | `app/Reports/Engines/*ReportEngine.php` |
| Hub + viewer | `platform.report-hub.*` |
| Export CSV | `platform.report-hub.export` (colunas visíveis) |

## Hubs e quantidade

| Hub GC | Qtd | Prefixo catálogo Gestão Hub |
|--------|-----|-------------------------|
| Cadastros | 9 | `cadastros.*` |
| Vendas | 17 | `vendas.*` |
| O.S. | 5 | `os.*` |
| Campo (Gestão Hub) | 5 | `campo.*` |
| Estoque | 10 | `estoque.*` |
| Financeiro | 10 | `financeiro.*` |
| Contratos | 10 | `contratos.*` |
| Fiscal | 3 | `fiscal.*` |
| Logs | 1 | `logs.*` |
| Atendimentos (Gestão Hub) | 2 | `atendimentos.*` |

Extensões Gestão Hub no hub (além da paridade GC): vendas PDV/trocas, logística de locação (envios, vistorias, reservas, faturamento, equipamentos/serviços locados), baixas, boletos, movimentações/transferências de estoque, aba Atendimentos. Atalhos de tela: DRE, fluxo de caixa. Retenções: menu Fiscal (`fiscal.reports.withholdings`), fora do hub.

## Mapeamento por relatório

### Cadastros

| ID Gestão Hub | GC | Fonte de dados |
|-----------|-----|----------------|
| `cadastros.clientes` | Clientes | `partners` (`is_client`) + endereço + vendedor |
| `cadastros.aniversariantes` | Aniversariantes | `partners.birth_date` (mês) |
| `cadastros.funcionarios` | Funcionários | `partners` (`is_employee`) |
| `cadastros.fornecedores` | Fornecedores | `partners` (`is_supplier`) |
| `cadastros.transportadoras` | Transportadoras | `partners` (`is_carrier`) |
| `cadastros.leads` | Leads | `partners` (`is_lead`) |
| `cadastros.representantes` | Representantes | `partners` (`is_representative`) |
| `cadastros.produtos` | Produtos | `products` + estoque + fiscal |
| `cadastros.servicos` | Serviços | `products` (`is_service`) |

### Vendas

| ID Gestão Hub | GC | Fonte |
|-----------|-----|-------|
| `vendas.vendas` | Vendas | `commercial_documents` (`sale` apenas; OS em `os.ordens`) |
| `vendas.produtos_vendidos` | Produtos vendidos | `commercial_document_items` |
| `vendas.devolucoes` | Devoluções | `commercial_documents` (sale_return) |
| `vendas.produtos_devolvidos` | Produtos devolvidos | itens de devolução |
| `vendas.servicos_prestados` | Serviços prestados | itens serviço |
| `vendas.clientes_mais_compram` | Ranking clientes | agregação por cliente |
| `vendas.orcamentos` | Orçamentos | `commercial_documents` (quotation) |
| `vendas.propostas` | Propostas | `commercial_documents` (proposal) |
| `vendas.negociacoes` | Negociações | `commercial_documents` (negotiation) |
| `vendas.assinaturas` | Assinaturas (GC) | `billing_cycle` (paridade com faturamento recorrente) |
| `vendas.comissao_*` | Comissões | `products.commission_percent` × total |
| `vendas.abc_*` | Curva ABC | Pareto na query |

### OS

| ID Gestão Hub | GC | Fonte |
|-----------|-----|-------|
| `os.ordens` | Ordens | `commercial_documents` (service_order) |
| `os.equipamentos` | Equipamentos | `metadata.equipments` |
| `os.situacao_tempo` | Situação × tempo | `document_status_intervals` |
| `os.comissao_*` | Comissões | commission engine |

### Campo (Field Service)

| ID Gestão Hub | Descrição | Fonte |
|-----------|-----|-------|
| `campo.visitas` | Visitas de campo | `field_visits` + O.S./parceiro/endereço |
| `campo.pendencias` | Pendências | `field_pendings` |
| `campo.despesas` | Despesas | `field_expenses` (+ rateio opcional) |
| `campo.formularios` | Formulários | `field_form_submissions` |
| `campo.situacao_tempo` | Situação × tempo (visita) | `field_visit_status_events` |

Alias legado: `os.visitas_campo` → `campo.visitas`.

### Estoque

| ID Gestão Hub | GC | Fonte |
|-----------|-----|-------|
| `estoque.saldo` | Estoque atual | `stock_balances` |
| `estoque.inventario` | Inventário na data | `stock_movements.balance_after` |
| `estoque.cotacoes` | Cotações | purchase_quote |
| `estoque.compras` | Compras | purchase_order |
| `estoque.produtos_comprados` | Itens compra | line items |
| `estoque.servicos_contratados` | Serviços compra | line items serviço |
| `estoque.equipamentos` | Equipamentos (cadastro) | `assets` |
| `estoque.abc_produtos` | Curva ABC estoque (GC) | Pareto valor em `stock_balances` × custo |

### Financeiro

| ID Gestão Hub | GC | Fonte |
|-----------|-----|-------|
| `financeiro.extrato` | Extrato | títulos + baixas + cash_flow |
| `financeiro.contas_pagar` | CP | `financial_titles` payable |
| `financeiro.contas_receber` | CR | `financial_titles` receivable |
| `financeiro.centro_custos` | Centro custos | `cash_flow_entries` |
| `financeiro.plano_contas` | Plano contas | cash flow por chart |
| `financeiro.contas_bancarias` | Contas bancárias | cash flow por account |

O DRE gerencial não entra neste hub. A tela própria é `financial.reports.dre` (`DreService` sobre `cash_flow_entries`).

### Contratos / Fiscal / Logs

Ver `ReportCatalog.php` — locações (`rental`), NF-e/NFC-e/NFS-e (`fiscal_documents.type`), logs Spatie (`activity`).

## Gaps tratados nesta entrega

- `partners.birth_date` — migration tenant
- `document_status_intervals` — histórico situação OS
- Export com colunas visíveis do viewer; PDF limita colunas default a `catalog_export.pdf_max_columns`
- Comissão básica via `commission_percent` do produto
- ABC via cálculo Pareto em memória (vendas, clientes e **estoque**)
- Cards hub: leads, representantes, propostas, negociações, equipamentos, assinaturas, ABC estoque
- Export listagem: `commercial-proposals`, `commercial-negotiations` (`ModuleListExportRegistrar`)
- Engines migrados para `buildReportResult` + `ReportColumnRegistry` (paridade colunas/TQL)

## Paridade listagem Gestão Hub

- Colunas e filtros TQL dos relatórios tabulares seguem `ReportColumnRegistry` e `ReportFilterSchema`, alinhados a `*ListExportColumns` / `*TqlFields` das listagens.
- Preview limitada (`per_page`); export/print usam `ReportFilters::EXPORT_PER_PAGE` com `meta.truncated` no viewer.
- Entrada única: menu **Hub Relatórios** (`platform.report-hub.index`); `/financial/reports` redireciona para a aba Financeiro.

## Fora de escopo

- Clone visual GC
- RF-GC-32 completo (motor de comissão avançado)
- Retenções Gestão Hub (mantido em `fiscal.reports.withholdings`)
- Cheques financeiros (sem modelo de domínio)
- Agendamentos GC (sem módulo equivalente no Gestão Hub)
- Id legado `contratos.servicos` / `contratos.assinaturas` — substituídos por `contratos.servicos_locados` e `vendas.assinaturas` / `contratos.faturamento`
