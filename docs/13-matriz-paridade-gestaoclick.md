# Matriz paridade ERP baseline

Checklist de paridade funcional com ERP baseline de referência. Cada `RF-GC` deve estar coberto por `RF-ERP` (ou RF de locação) com tela, onda e critério de aceite definidos.

**Meta:** 100% do núcleo ERP baseline com onda definida na v1.

---

## Legenda de status

| Status | Significado |
|--------|-------------|
| ⏳ | Planejado — onda definida, não iniciado |
| 🔄 | Em progresso |
| ✅ | Entregue e validado |
| 🔶 | Stub — fluxo completo, integração externa simulada |
| ❌ | Fora v1 |

---

## Checklist RF-GC-01 a RF-GC-32

| RF-GC | Requisito | RF-ERP | Onda | Tela Gestão Hub | Critério aceite mínimo | Status |
|-------|-----------|--------|------|-------------|------------------------|--------|
| RF-GC-01 | Cadastro cliente/fornecedor/transportadora/funcionário | RF-ERP-26, RF-PAR-* | 1 | Parceiros | CRUD 4 papéis + abas + EAV | ✅ |
| RF-GC-02 | Produto 8 abas + serviço 4 abas | RF-ERP-27, RF-PRD-* | 1–2 | Produtos | Formulário multi-aba completo | ✅ |
| RF-GC-03 | Valores de venda (lucro/preço, tabelas) | RF-ERP-09, RF-PRC-05 | 2 | Produtos / Valores | Grid lucro/preço funcional | 🔄 |
| RF-GC-04 | Grades/variações + etiquetas | RF-ERP-07 | 2 | Produtos / Detalhes | Variações CRUD + studio etiquetas + print produtos | 🔄 |
| RF-GC-05 | Composição/BOM + fornecedores produto | RF-ERP-08 | 2 | Produtos / Composição | BOM + fornecedores vinculados | ✅ |
| RF-GC-06 | Orçamento prod/serv | RF-ERP-01 | 2 | Comercial / Orçamentos | Grid, validade, intro, pagamento | 🔄 |
| RF-GC-07 | Venda prod/serv + canal + frete + parcelamento | RF-ERP-02 | 3 | Comercial / Vendas | Pedido completo + situações | 🔶 |
| RF-GC-08 | Devolução venda | RF-ERP-03 | 3 | Comercial / Devoluções | Troca vinculada + estorno | 🔶 |
| RF-GC-09 | O.S. + painel prazos×prioridade×faturamento | RF-ERP-04 | 3 | O.S. / Painel | 4 widgets operacionais | 🔶 |
| RF-GC-10 | Estoque mov/ajuste/transfer + import | RF-ERP-05, RF-PRD-03 | 1–3 | Estoque | Movimentações + import planilha | 🔄 |
| RF-GC-11 | Compras + cotações fornecedor | RF-ERP-06 | 3 | Compras | Pedido + cotações | 🔶 |
| RF-GC-12 | CR/CP + parcelamento + contas fixas + rateio | RF-ERP-15, RF-FIN-* | 5 | Financeiro | Títulos + contas fixas | 🔶 |
| RF-GC-13 | Plano contas, centros, caixas, formas pagamento | RF-ERP-15, RF-FIN-06 | 5 | Config / Financeiro | Auxiliares completos | 🔶 |
| RF-GC-14 | DRE + fluxo caixa (5 visões) | RF-ERP-15 | 5 | Financeiro / Fluxo | 5 visões provisionado/realizado | 🔶 |
| RF-GC-15 | Boletos gerar/remessa/retorno | RF-ERP-16 | 5–6 | Financeiro / Boletos | 🔶 Stub remessa/retorno | ⏳ |
| RF-GC-16 | Conciliação import extrato | RF-ERP-17 | 6 | Financeiro / Conciliação | 🔶 Import + match manual | 🔶 |
| RF-GC-17 | Tributações 6 abas + estados + IBS/CBS | RF-ERP-25, RF-FAT-05 | 1 | Fiscal / Tributações | 6 abas + UFs + reforma | 🔄 |
| RF-GC-18 | Naturezas + atividades serviço | RF-ERP-25 | 1 | Fiscal / Naturezas | CRUD + vínculo produto | ✅ |
| RF-GC-19 | NF-e/NFS-e/NFC-e/NF compras | RF-ERP-13, 14 | 4 | Fiscal / Documentos | 🔶 Fluxo completo stub | 🔶 |
| RF-GC-20 | Carta correção + inutilizar numeração | RF-ERP-13 | 4 | Fiscal / Documentos | 🔶 Stub | 🔶 |
| RF-GC-21 | Locação recorrência + fatura antecipada + e-mail | RF-ERP-10, RF-REC-* | 2–4 | Comercial / Locações | Recorrência + gerar fatura | 🔄 |
| RF-GC-22 | Contratos serviço + assinaturas recorrentes | RF-ERP-11 | 4 | Comercial / Contratos | Contrato serviço + ciclos | 🔶 |
| RF-GC-23 | Devoluções locação (retirada + relatório) | RF-ERP-12, RF-OPE-* | 3–4 | Operações / Retirada | Seção retirada + relatório | 🔶 |
| RF-GC-24 | e-Assinaturas lote | RF-ERP-22 | 4 | Documentos / Assinaturas | 🔶 Clicksign stub | 🔶 |
| RF-GC-25 | Relatórios 8 hubs (~40 relatórios) | RF-ERP-18 | 5–6 | Relatórios | 8 hubs nomeados | 🔶 |
| RF-GC-26 | Situações configuráveis + flags estoque/financeiro | RF-ERP-23 | 1 | Config / Situações | Situações por módulo | ✅ |
| RF-GC-27 | Campos extras (EAV) todos módulos | RF-ERP-23, RF-CF-* | 1 | Config / Campos custom | EAV em formulários e filtros | ✅ |
| RF-GC-28 | Modelos e-mail/mensagem por módulo | RF-ERP-22 | 4 | Config / E-mail | Templates por módulo | ⏳ |
| RF-GC-29 | Listagens TQL + colunas + período + mais ações | RF-ERP-24, RF-UX-10 | 0–1 | Parceiros, Produtos | FilterBuilder + colunas + export CSV | ✅ |
| RF-GC-30 | Cockpit financeiro + gráficos | RF-ERP-19 | 2–5 | Cockpit | Widgets + gráficos Highcharts | ✅ |
| RF-GC-31 | PDV balcão + balanças | RF-ERP-20 | 6 | PDV | 🔶 Simplificado + stub balanças | 🔶 |
| RF-GC-32 | Comissionamento + metas | RF-ERP-21 | 5–6 | Config / Comissões | Regras + relatório metas | ⏳ |

🔶 = fluxo stub ou CRUD básico entregue; integração externa ou profundidade GC completa pós-v1.

---

## Extensões Gestão Hub além do baseline

Funcionalidades que **excedem** paridade ERP baseline:

| Extensão | RF | Onda |
|----------|-----|------|
| Disponibilidade confirmada/projetada/risco separadas | RF-DSP-* | 2 |
| Calendário multi-visão (produto, bem, filial, contrato) | RF-DSP-02 | 2 |
| Wizard locação 22 etapas | RF-COM-03 | 2 |
| Operação física completa (separação→vistoria) | RF-OPE-* | 3 |
| Compromisso operacional unificado | RF-DSP-03, RF-DSP-04 | 2–3 |
| Abas de workspace multitarefa | RF-UX-09 | 0 |
| Filtros TQL campo a campo | RF-UX-10 | 0–1 |
| Chat IA com action registry | RF-IA-* | 7 |

---

## Gaps explícitos v1

| Item | Decisão |
|------|---------|
| SEFAZ/prefeitura real | Stub interno v1 |
| Clicksign produção | Stub v1 |
| PDV NFC-e tempo real | Simplificado v1 |
| 40 relatórios completos | Hubs + engines parciais v1 |
| Permissões Spatie enforced | Planejado pós-bootstrap |

---

*Última atualização: implementação ondas 0–7 — testes Pest 110+.*

---

## Sub-matriz por aba/seção (paridade campo a campo)

Critério **done** por aba: UI + validação + persistência + show/listagem.

### RF-GC-01 — Parceiro (7 seções GC)

| Seção | Campos GC | Gestão Hub | Status pós-Onda A |
|-------|-----------|--------|-------------------|
| Dados gerais | tipo, nome, doc condicional, IE/IM/RG, site, fax | PartnerForm + migration fiscal | 🔄 |
| Endereços | tipo, compl., principal | enderecos tab | 🔄 |
| Contatos | função/tipo, whatsapp, principal | contatos tab | 🔄 |
| Financeiro | limite, exceder crédito, vendedor, bancos | financeiro tab | 🔄 |
| Foto | upload | stub pós-save | 🔶 |
| Anexos | upload múltiplo | stub | 🔶 |
| Observações | pública + interna | observacoes tab | 🔄 |

Condicionais: PF (CPF/RG) · PJ (CNPJ/IE/IM) · Estrangeiro (doc estrangeiro) — `useConditionalFields`.

### RF-GC-02 — Produto (8 abas)

| Aba | GC | Gestão Hub | Status |
|-----|-----|--------|--------|
| Dados | EAN, toggles, dimensões, conversão | ProductForm dados | 🔄 |
| Detalhes | PDV, comissão, variações cond. | detalhes | 🔄 |
| Valores | custo + despesas + grid tabelas | custo final + 1 preço | 🔄 |
| Estoque | min/máx | stock_min/max | 🔄 |
| Fotos | create upload | pós-save | 🔄 |
| Fiscal | NCM/CEST/origem/FCI | fiscal tab | 🔄 |
| Composição | BOM cond. | composicao | ✅ |
| Fornecedores | grid | fornecedores | ✅ |

### RF-GC-02 — Serviço (4 abas)

| Aba | GC | Status |
|-----|-----|--------|
| Dados | nome, código, custo, venda | 🔄 |
| Fotos | upload | 🔄 |
| Fiscal | NFS-e ISS/PIS/COFINS/retenções | 🔄 |
| Fornecedores | grid | ✅ |

### RF-GC-06/07 — Orçamento/Venda (10 seções)

| Seção | Status |
|-------|--------|
| Dados · Produtos · Serviços · Transporte · Entrega · Total · Pagamento · Anexos · Obs. · Obs. internas | 🔄 `CommercialDocumentForm` |

Inventário completo: [`docs/14-inventario-telas-gestaoclick.md`](14-inventario-telas-gestaoclick.md).

