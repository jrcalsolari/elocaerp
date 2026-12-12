# Matriz de rastreabilidade

Vincula requisitos funcionais (RF), regras de negócio (RN), telas, testes e paridade ERP baseline (RF-GC).

---

## Convenção

| Coluna | Significado |
|--------|-------------|
| RF | Requisito funcional Gestão Hub |
| RF-GC | Requisito paridade ERP baseline |
| RN | Regra de negócio |
| Tela | Módulo/rota principal |
| CA | Cenário de aceite |
| Onda | Fase de entrega |

---

## Mapeamento RF-GC → RF-ERP

Cada RF-GC deve estar coberto por RF-ERP (ou RF de locação) com onda definida. Detalhe completo: [13 — Matriz paridade](13-matriz-paridade-gestaoclick.md).

| RF-GC | RF-ERP / RF-* | Onda |
|-------|---------------|------|
| RF-GC-01 | RF-ERP-26, RF-PAR-* | 1 |
| RF-GC-02 | RF-ERP-27, RF-PRD-* | 1–2 |
| RF-GC-03 | RF-ERP-09, RF-PRC-05 | 2 |
| RF-GC-04 | RF-ERP-07 | 2 |
| RF-GC-05 | RF-ERP-08 | 2 |
| RF-GC-06 | RF-ERP-01 | 2 |
| RF-GC-07 | RF-ERP-02 | 3 |
| RF-GC-08 | RF-ERP-03 | 3 |
| RF-GC-09 | RF-ERP-04 | 3 |
| RF-GC-10 | RF-ERP-05, RF-PRD-03 | 1–3 |
| RF-GC-11 | RF-ERP-06 | 3 |
| RF-GC-12 | RF-ERP-15, RF-FIN-* | 5 |
| RF-GC-13 | RF-ERP-15, RF-FIN-06 | 5 |
| RF-GC-14 | RF-ERP-15 | 5 |
| RF-GC-15 | RF-ERP-16 | 5–6 |
| RF-GC-16 | RF-ERP-17 | 6 |
| RF-GC-17 | RF-ERP-25, RF-FAT-05 | 1 |
| RF-GC-18 | RF-ERP-25 | 1 |
| RF-GC-19 | RF-ERP-13, 14 | 4 |
| RF-GC-20 | RF-ERP-13 | 4 |
| RF-GC-21 | RF-ERP-10, RF-REC-* | 2–4 |
| RF-GC-22 | RF-ERP-11 | 4 |
| RF-GC-23 | RF-ERP-12, RF-OPE-* | 3–4 |
| RF-GC-24 | RF-ERP-22 | 4 |
| RF-GC-25 | RF-ERP-18 | 5–6 |
| RF-GC-26 | RF-ERP-23 | 1 |
| RF-GC-27 | RF-ERP-23, RF-CF-* | 1 |
| RF-GC-28 | RF-ERP-22 | 4 |
| RF-GC-29 | RF-ERP-24, RF-UX-10 | 0–1 |
| RF-GC-30 | RF-ERP-19 | 2–5 |
| RF-GC-31 | RF-ERP-20 | 6 |
| RF-GC-32 | RF-ERP-21 | 5–6 |

---

## Amostra — locação e operação

| RF | RN | Tela | CA | Onda |
|----|----|------|-----|------|
| RF-COM-03 | RN-COM-01, RN-COM-02 | Comercial / Locações / Wizard | CA-01, CA-12, CA-20 | 2 |
| RF-DSP-01 | RN-DSP-01, RN-DSP-02 | Disponibilidade / Consulta | CA-17, CA-18, CA-21 | 2 |
| RF-DSP-02 | RN-DSP-06, RN-DSP-09 | Disponibilidade / Calendário | CA-19, CA-24 | 2 |
| RF-OPE-01 | RN-OPE-03 | Operações / Separações | CA-02, CA-12 | 3 |
| RF-OPE-02 | RN-OPE-02 | Operações / Envios | CA-13 | 3 |
| RF-OPE-03 | RN-OPE-01 | Operações / Retornos | CA-03, CA-14, CA-16, CA-23 | 3 |
| RF-OPE-04 | RN-OPE-04, RN-OPE-05 | Operações / Vistorias | CA-08, CA-23 | 3 |
| RF-OPE-05 | RN-OPE-06 | Operações / Substituições | CA-15 | 3 |
| RF-TKT-01 | RN-TKT-01, RN-TKT-02 | Operações / Chamados | CA-TKT-01 | 3 |
| RF-TKT-02 | RN-TKT-07 | Operações / Chamados (create) | CA-TKT-02 | 3 |
| RF-TKT-03 | RN-TKT-12 | Operações / Chamados (create) | CA-TKT-01, CA-TKT-09 | 3 |
| RF-TKT-04 | RN-TKT-06, RN-TKT-12 | Operações / Chamados (detalhe) | CA-TKT-06, CA-TKT-09 | 3 |
| RF-TKT-05 | RN-TKT-04, RN-TKT-05 | Operações / Chamados (sidebar SLA) | CA-TKT-03, CA-TKT-04 | 3 |
| RF-TKT-06 | RN-TKT-09, RN-TKT-10 | Operações / Chamados (detalhe) | CA-TKT-05 | 3 |
| RF-TKT-07 | RN-TKT-08 | Operações / Chamados (ações) | CA-TKT-05 | 3 |
| RF-TKT-08 | RN-TKT-11 | Operações / Chamados → O.S. | CA-TKT-07, CA-TKT-08 | 3 |
| RF-TKT-09 | RN-TKT-03, RN-TKT-04 | Config / Filiais / Atendimento | CA-TKT-03, CA-TKT-04 | 3 |
| RF-REC-01 | RN-REC-01 | Comercial / Locações | CA-04, CA-11 | 2, 5 |
| RF-REC-04 | RN-REC-03, RN-REC-04 | Comercial / Renovação | CA-05, CA-11 | 3, 5 |
| RF-FIN-02 | RN-FIN-03 | Financeiro / Baixas | CA-06 | 5 |
| RF-FIN-04 | RN-FIN-02 | Financeiro / A Pagar | CA-07 | 5 |
| RF-FAT-01 | RN-FAT-01, RN-FAT-27 | Fiscal / Faturamento | TaxCalculationTest | 4 |
| RF-FAT-05 | RN-FAT-07–45 | Fiscal / Simulador, Tributações | TaxCalculationTest | 1–4 |
| RF-ERP-25 | RN-FAT-04, RN-FAT-15 | Fiscal / Tributações, Naturezas | TaxGroupTest | 1 |
| RF-ERP-13 | RN-FAT-05, RN-FAT-19 | Fiscal / Documentos | Wave4DocumentsTest | 4 |
| RF-GC-19 | RN-FAT-05 | Fiscal / Documentos | Wave4DocumentsTest | 4 |
| RF-GC-21 | RN-FAT-28, RN-FAT-40 | Fiscal / Faturamento, Comercial / Locações | BillingCycleTest | 4 |

---

## Amostra — Onda 0

| RF | RN | Tela | Teste | Onda |
|----|----|------|-------|------|
| RF-MT-02 | — | — (infra) | Feature tenancy | 0 |
| RF-UX-09 | — | AppShell / WorkspaceTabBar | E2E abas | 0 |
| RF-UX-10 | — | Parceiros / Lista | Feature TQL | 0 |
| RF-ERP-24 parcial | — | Parceiros / Lista | Feature filtros | 0 |
| RF-GC-29 parcial | — | Parceiros / Lista | Feature filtros | 0 |

---

## Uso em desenvolvimento

1. Ao implementar RF, registrar RN associadas e telas afetadas
2. Vincular CA cobertos em commits/PRs (`CA-04`, `RF-DSP-01`)
3. Validar paridade RF-GC na onda correspondente antes de aprovar entrega
4. Expandir tabelas deste documento conforme módulos avançam

### RN-UNQ — Unicidade de cadastros

| RF | RN | Tela / módulo | Testes |
|----|-----|---------------|--------|
| RF-PAR-05 | RN-UNQ-PAR-01, RN-UNQ-PAR-02 | Partners (todos os papéis) | `PartnerDocumentUniqueTest` |
| RF-PRD-08 | RN-UNQ-PRD-01/02/03, RN-UNQ-SRV-01 | Products, Services, Assets | `CatalogUniqueTest` |
| RF-MT-04 | RN-UNQ-ORG-01/02/03 | Branches, Settings/Warehouses | `CatalogUniqueTest` |
| RF-GC-12 | RN-UNQ-CFG-02/03/08/09 | Settings financeiros | `CatalogUniqueTest` |
| RF-GC-17 | RN-UNQ-FIS-01/03/04 | Fiscal/NCM, ServiceActivities, ContractTemplates | `CatalogUniqueTest` |
| RF-ERP-26 | RN-UNQ-CFG-04/05/06 | Settings lookups | `CatalogUniqueTest` |
| RF-ERP-01 | RN-UNQ-COM-01 | Commercial/PriceTables | `CatalogUniqueTest` |

Matriz completa RF-GC com critérios de aceite mínimos: [13 — Matriz paridade](13-matriz-paridade-gestaoclick.md).
