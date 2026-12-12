# Roadmap funcional

Entregas em **7 ondas** (0 a 7). Cada onda exige aprovação antes da seguinte. Critérios de qualidade: RF/RN documentados, CAs cobertos por testes, paridade RF-GC validada, premissas respeitadas.

---

## Visão geral

```mermaid
gantt
    title Gestão Hub — Ondas funcionais
    dateFormat YYYY-MM
    axisFormat %Q

    section Fundação
    Onda 0 Bootstrap           :o0, 2026-08, 1M
    Onda 1 Cadastros+Fiscal    :o1, after o0, 2M

    section Comercial
    Onda 2 Locação+Disponib.   :o2, after o1, 2M

    section Operação
    Onda 3 Física+Vendas+OS    :o3, after o2, 2M

    section Documentos
    Onda 4 Contratos+Fiscal    :o4, after o3, 2M

    section Financeiro
    Onda 5 Títulos+Relatórios  :o5, after o4, 2M

    section Plataforma
    Onda 6 API+PDV+Relatórios  :o6, after o5, 2M

    section IA
    Onda 7 Agentes IA          :o7, after o6, 1M
```

---

## Onda 0 — Bootstrap

**Entregável:** aplicação executável com UX base.

- Laravel + Breeze Inertia React
- Multi-tenancy (subdomínio, database por tenant)
- AppShell + WorkspaceTabBar + sidebar
- FilterBuilder TQL (backend + React)
- Cockpit inicial + listagem parceiros com filtros
- Documentação funcional (docs/)
- CI básico (Pest, Pint, build)

**RF principais:** RF-MT-02, RF-UX-09, RF-UX-10, RF-ERP-24 parcial, RF-GC-29 parcial

---

## Onda 1 — Fundação

**Entregável:** cadastros, fiscal parametrizado, estoque base.

- Tenant onboarding, usuários, perfis, filiais
- Parceiros (4 papéis GC) + campos extras + situações
- Produto/serviço multi-aba + modos de controle + bens seriados
- Tributações 6 abas, naturezas, atividades serviço, simulador
- Estoque: saldos, movimentações, ajustes, transferências
- DataTable + TQL em listagens de cadastro
- Auditoria, anexos, comentários

**RF principais:** RF-PAR-*, RF-PRD-*, RF-ERP-25, 26, 27, 23, RF-GC-01, 02, 17, 18, 26, 27

---

## Onda 2 — Comercial locação

**Entregável:** wizard locação, disponibilidade, orçamentos.

- Valores venda, grades, BOM, fornecedores produto
- Orçamentos produto/serviço
- Locação modo ERP baseline (recorrência, fatura, entrega)
- Negociação → proposta → locação → contrato (wizard 22 etapas)
- Disponibilidade, calendário, reserva/alocação
- Cockpit widgets financeiros básicos

**RF principais:** RF-COM-*, RF-DSP-*, RF-REC-*, RF-ERP-01, 07–10, RF-GC-03–06, 21 parcial, 30 início

**CAs:** 04, 17, 18, 19, 20, 21, 24

---

## Onda 3 — Operação física

**Entregável:** ciclo completo separação→retorno + vendas/OS/compras.

- Separação, envio, retorno, vistoria, substituição, manutenção, renovação
- Vendas, devoluções, O.S. + painel widgets
- Compras + cotações
- Estoque: import planilha/NF, etiquetas
- Devoluções locação operacional

**RF principais:** RF-OPE-*, RF-ERP-02–06, 12, RF-GC-07–11, 23 parcial

**CAs:** 02, 03, 05, 08, 12–16, 22, 23, 25

---

## Onda 4 — Documentos e fiscal

**Entregável:** contratos, assinatura, faturamento, emissão stub.

- Modelos Word/PDF + placeholders + condicionais
- Clicksign stub + e-assinaturas lote + modelos e-mail
- Faturamento por ciclo/antecipado/proporcional
- NF-e/NFS-e/NFC-e/NF compras stub + import XML + carta correção
- Contratos serviço + assinaturas recorrentes
- Locação GC faturamento completo

**RF principais:** RF-DOC-*, RF-FAT-*, RF-ERP-10 completo, 11, 13, 14, 22, RF-GC-19–22, 24, 28

**CAs:** 01

---

## Onda 5 — Financeiro

**Entregável:** títulos, baixas, fluxo, relatórios iniciais.

- CR/CP unificado, parcelas, contas fixas, rateio
- Plano contas, centros, DRE, fluxo 5 visões
- Baixas parciais, estornos, despesa imediata
- Boletos stub remessa/retorno
- Comissionamento + metas
- Relatórios hubs cadastros, financeiro, contratos
- Cockpit gráficos completos

**RF principais:** RF-FIN-*, RF-ERP-15, 16, 18 início, 19 completo, 21, RF-GC-12–15, 25 parcial, 30 completo, 32

**CAs:** 06, 07, 11

---

## Onda 6 — Plataforma

**Entregável:** API, integrações, PDV, conciliação, relatórios restantes.

- Sanctum (tokens first-party) + OAuth 2.0 Passport (terceiros) + API REST v1 + webhooks
- Import/export CSV
- Relatórios hubs vendas, O.S., estoque, fiscal, logs (~40 total)
- Conciliação bancária stub
- PDV balcão simplificado + caixa + balanças stub
- Hooks marketplace/bancos

**RF principais:** RF-PLT-*, RF-ERP-17, 18 completo, 20, RF-GC-16, 25 completo, 31

**CAs:** 09

---

## Onda 7 — Agentes IA

**Entregável:** chat operacional seguro.

- Interface chat + action registry
- Mesmas permissões e services do usuário
- Confirmação para ações críticas
- Testes: não inventar disponibilidade/valores

**RF principais:** RF-IA-*

**CAs:** 10

---

## Dependências entre ondas

```
Onda 0 → Onda 1 → Onda 2 → Onda 3 → Onda 4 → Onda 5 → Onda 6 → Onda 7
              ↘ fiscal parametrizado obrigatório antes de faturamento (Onda 4+)
              ↘ locação (Onda 2) antes de operação física (Onda 3)
              ↘ faturamento (Onda 4) antes de financeiro (Onda 5)
              ↘ services estáveis antes de API/IA (Onda 6–7)
```

Detalhamento de épicos: [08 — Backlog](08-backlog.md).
