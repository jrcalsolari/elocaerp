# Inventário de telas GestãoClick × Gestão Hub

Auditoria obrigatória antes de implementação. Critério **done** por aba: UI + validação + persistência + exibição em show/listagem.

**Total entradas de menu GC:** ~160 (104 operacionais + 47 sub-relatórios + 8 hubs + logs)

Legenda status Gestão Hub: **existe** · **parcial** · **ausente**

---

## Metodologia

1. Listagem → colunas, busca, mais ações, import/export
2. Adicionar → cada aba/seção
3. Editar → paridade create/edit
4. Re-auditar com campos condicionais (PF/PJ/ES, toggles produto, etc.)

---

## Início (1)

| Tela GC | URL | Tipo | Abas | Gestão Hub | Rota |
|---------|-----|------|------|--------|------|
| Cockpit | `/inicio` | painel | — | existe | `cockpit.index` |

---

## Cadastros (7 + hub 7 relat.)

| Tela GC | URL | Form abas/seções | Gestão Hub | Rota Gestão Hub |
|---------|-----|------------------|--------|-------------|
| Clientes | `/clientes` | 7 seções + PF/PJ/ES | parcial | `partners.index` |
| Fornecedores | `/fornecedores` | idem + bancos | parcial | `partners.index` |
| Funcionários | `/funcionarios` | idem + comissão | parcial | `partners.index` |
| Transportadoras | `/transportadoras` | idem | parcial | `partners.index` |
| Tipos contatos | `/tipos_contatos` | config | parcial | `settings.contact-types.index` |
| Tipos endereços | `/tipos_enderecos` | config | parcial | `settings.address-types.index` |
| Campos extras | `/atributos_clientes` | config EAV | parcial | `settings.custom-fields.index` |
| Hub relat. cadastros | `/relatorios_cadastros` | 7 sub | parcial | `platform.report-hub.show/cadastros` |

### Parceiro — checklist aba a aba

| Seção GC | Campos principais | Gestão Hub antes | Meta Onda A1 |
|----------|-------------------|--------------|--------------|
| Dados gerais | tipo, nome, doc condicional, IE/IM/RG | parcial | ✅ condicionais PF/PJ/ES |
| Endereços | tipo, CEP, compl., principal | parcial | ✅ complemento + tipo |
| Contatos | nome, função, e-mail, tel | parcial | ✅ whatsapp + principal |
| Financeiro | limite, exceder crédito, vendedor | ausente | ✅ aba Financeiro |
| Foto | upload avatar | ausente | 🔶 stub |
| Anexos | upload múltiplo | ausente | 🔶 notas + stub |
| Observações | obs. pública/interna | ausente | ✅ aba Observações |

---

## Itens (8 + hub 2 relat.)

| Tela GC | URL | Abas form | Gestão Hub | Rota |
|---------|-----|-----------|--------|------|
| Produtos | `/produtos/adicionar` | 8 | parcial | `products.*` |
| Serviços | `/servicos/adicionar` | 4 | parcial | `services.*` |
| Etiquetas | `/etiquetas` | config | parcial → studio + print | `settings.product-labels.index` |
| Valores venda | `/tipos_valores_produtos` | config | parcial | `commercial.price-tables.index` |
| Grupos produtos | `/grupos_produtos` | listagem | parcial | `products.index` (categoria) |
| Unidades | `/unidades_produtos` | listagem | parcial | `settings.product-units.index` |
| Grades | `/grades` | listagem | parcial | ProductForm Detalhes |
| Campos extras | `/atributos_produtos` | config | parcial | `settings.custom-fields.index` |

### Produto — 8 abas

| Aba | GC | Gestão Hub meta |
|-----|-----|-------------|
| Dados | EAN, toggles, dimensões, conversão | ✅ Onda A2 |
| Detalhes | PDV, comissão, variações | ✅ Onda A2 |
| Valores | grid multi-tabela | parcial (custo + margem) |
| Estoque | min/máx/qty | ✅ Onda A2 |
| Fotos | upload create | parcial (pós-save) |
| Fiscal | NCM, CEST, origem, FCI | ✅ Onda A2 |
| Composição | BOM condicional | existe |
| Fornecedores | grid | existe |

### Serviço — 4 abas

| Aba | GC | Gestão Hub meta |
|-----|-----|-------------|
| Dados gerais | nome, código, custo, venda | ✅ |
| Fotos | upload | parcial |
| Fiscal | NFS-e ISS/PIS/COFINS/retenções | ✅ Onda A3 |
| Fornecedores | grid | existe |

---

## Orçamentos (6 + hub)

| Tela | Seções (10) | Gestão Hub | Rota |
|------|-------------|--------|------|
| Orç. produtos | 10 seções | parcial → Onda B1 | `commercial.quotations.create` |
| Orç. serviços | 10 seções | parcial | `commercial.quotations.create` |
| Situações/extras/modelos | config | parcial | `settings.statuses.index` |

Seções orçamento: Dados · Produtos · Serviços · Transporte · Endereço entrega · Total · Pagamento · Anexos · Obs. · Obs. internas

---

## Vendas (10 + hub 12 relat.)

| Tela | Gestão Hub | Rota |
|------|--------|------|
| Vendas prod/serv | parcial → Onda B2 | `operation.sales.*` |
| PDV balcão | parcial | `platform.pdv.index` |
| Devoluções | parcial → Onda B2 | `operation.returns.*` |
| Canais/balanças/modelos | ausente | stub config |

---

## Ordens de serviço (6 + hub 5 relat.)

| Tela | Seções (10) | Gestão Hub | Rota |
|------|-------------|--------|------|
| Gerenciar O.S. | 10 | parcial → Onda C | `operation.service-orders.*` |
| Painel Kanban | painel | parcial → Onda C | `operation.service-orders.panel` |
| Opções | config | parcial | `settings.statuses.index` |

---

## Estoque e Compras (10 + hub 6 relat.)

| Tela | Gestão Hub | Rota |
|------|--------|------|
| Movimentações | parcial | `stock.movements.index` |
| Ajustes | parcial | `stock.index` + `stock.adjust` |
| Transferências | parcial → Onda C | `stock.transfers.index` |
| Cotações compra | parcial → Onda C | `operation.purchase-quotes.index` |
| Compras prod/serv | parcial | `operation.purchases.*` |

---

## Financeiro (20 + hub 8 relat.)

| Tela | Gestão Hub | Rota |
|------|--------|------|
| Contas a pagar | parcial → Onda D | `financial.titles.index?direction=payable` |
| Contas a receber | parcial → Onda D | `financial.titles.index?direction=receivable` |
| DRE gerencial | parcial | `financial.reports.dre` |
| Fluxo caixa (5 visões) | parcial | `financial.cash-flow.index` |
| Boletos (3 telas) | ausente | stub Onda D |
| Caixas/centros/conciliação | parcial | `platform.bank-reconciliation.index` |
| Plano contas/formas/contas | parcial | `settings.*` |

---

## Fiscal (12 + hub 3 relat.)

| Tela | Abas | Gestão Hub | Rota |
|------|------|--------|------|
| NF-e/NFS-e/NFC-e | multi | parcial stub | `fiscal.documents.*` |
| Tributações | 6 | parcial | `fiscal.tax-groups.*` |
| Naturezas/atividades | — | existe | `fiscal.operation-natures.*` |
| Certificado/import/config | — | ausente stub | Onda E |

---

## Contratos (7 + hub 6 relat.)

| Tela | Gestão Hub | Rota |
|------|--------|------|
| Serviços/locações/assinaturas | parcial | `fiscal.contracts.*`, wizard locação |
| Opções | parcial | config |

---

## Atendimentos (1)

| Tela | Gestão Hub | Rota |
|------|--------|------|
| Chamados | implementado (UI interna) | `operation.tickets.index`, `operation.tickets.show`; filial aba Atendimento |

---

## Relatórios (8 hubs + logs)

| Hub | Sub-relatórios ~ | Gestão Hub |
|-----|------------------|--------|
| Cadastros | 7 | `platform.report-hub.show/cadastros` |
| Vendas | 12 | parcial |
| O.S. | 5 | parcial |
| Estoque | 6 | parcial |
| Financeiro | 8 | parcial |
| Contratos | 6 | parcial |
| Fiscal | 3 | parcial |
| Logs | 1 | parcial |

---

## Configurações (8)

| Tela | Abas (7) | Gestão Hub | Rota |
|------|----------|--------|------|
| Gerais | 7 abas | parcial Onda G | `settings.general.index` |
| Usuários | — | existe | `settings.users.index` |
| Empresa/lojas | — | parcial | `branches.index` |

---

## Extensões Gestão Hub (manter além do GC)

Disponibilidade · Wizard locação 22 etapas · Envios/retornos/vistorias · Bens seriados · Simulador fiscal · Webhooks · Chat IA · TQL · Workspace tabs · Parceiros unificados

---

## Resumo paridade (pós-implementação ondas A–H)

| Status | ~Telas GC |
|--------|-----------|
| existe | ~45 (28%) |
| parcial | ~85 (53%) |
| ausente | ~30 (19%) |

*Atualizado na execução do plano de paridade — Fase 0 completa.*
