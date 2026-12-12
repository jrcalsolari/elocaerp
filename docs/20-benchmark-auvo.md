# Benchmark Auvo × LocERP (web + apps)

Análise competitiva entre a **Auvo** (Field Service / CMMS) e o **LocERP (Gestão Hub)**, com foco em operação de equipes externas. Atualizado com pesquisa pública Auvo (2026) e rastreabilidade interna Field F0–F9.

**Documentos relacionados:** [18 — Field Service](18-field-service.md), [19 — Rastreabilidade Field](19-field-rastreabilidade.md), [08 — Backlog](08-backlog.md) (épico pós-benchmark), [10 — Decisões](10-premissas-e-decisoes-pendentes.md) (ICP).

---

## Contexto dos produtos

| | **Auvo** | **LocERP (Gestão Hub)** |
|---|----------|-------------------------|
| Posicionamento | Field Service puro (do chamado ao faturamento) | ERP de **locação** + comercial/financeiro/fiscal + **Field Service** incremental |
| Linhas | **Auvo Service** (prestador técnico B2B) e **Auvo OPS** (CMMS, ativos críticos, multi-site) | Um tenant: locação, O.S., chamados, estoque, títulos, fiscal, cockpit |
| Apps | Apps na loja (Service e OPS separados) | `apps/field-technician`, `apps/field-manager` (F7); publicação stores fora do escopo operacional em [19](19-field-rastreabilidade.md) |

Comparar feature a feature faz sentido na faixa **operação externa**. A Auvo não compete com locação, expedição de bens alugados ou PDV. O LocERP não pretende ser CMMS industrial completo como **Auvo OPS** + **Jonas IA**.

### Decisão de ICP (stakeholder)

**Escolha registrada:** **Locação + field integrado** — H1 paridade Auvo Service onde impacta retenção; H2 portal cliente; H3 OPS somente sob demanda. Ver [10 — Decisões](10-premissas-e-decisoes-pendentes.md#decisão-icp-benchmark-auvo).

```mermaid
flowchart LR
  subgraph auvo [Auvo Service]
    C1[Chamado Central/AuvoDesk]
    C2[Orçamento]
    C3[Agenda despacho]
    C4[App técnico offline]
    C5[Evidências e laudo]
    C6[Cobrança]
  end
  subgraph locerp [LocERP]
    L1[Chamados Kanban SLA]
    L2[Proposta comercial ERP]
    L3[Field visitas despacho mapa]
    L4[Apps Expo sync offline]
    L5[Forms assinatura fotos]
    L6[Títulos fiscal NF]
    L7[Locação operação física]
  end
  C1 --> L1
  C3 --> L3
  C4 --> L4
  C6 --> L6
  L7 -.->|sem equivalente Auvo| L7
```

### Fontes Auvo (web)

- [Software Field Service](https://www.auvo.com/)
- [App de campo](https://www.auvo.com/app-de-campo)
- [AuvoDesk](https://www.auvo.com/auvodesk)
- [Software PMOC](https://www.auvo.com/software-pmoc)
- [Auvo OPS](https://www.auvo.com/auvo-ops)
- [Jonas IA](https://www.auvo.com/jonas-ia)
- [Pesquisa de satisfação](https://www.auvo.com/pesquisa-de-satisfacao)
- [Km rodado (central de ajuda)](https://ajuda.auvo.com.br/knowledge/obter-relat%C3%B3rio-km-rodado-auvo-web)

---

## Paridade forte (LocERP ≈ Auvo Service)

| Capacidade | LocERP | Referência |
|------------|--------|------------|
| O.S. digital + visitas filhas | `commercial_documents` + `field_visits` | [18-field-service.md](18-field-service.md) |
| App técnico: agenda, transições, check-in, offline + sync | `sync/pull`, `sync/push`, fila no app | [19-field-rastreabilidade.md](19-field-rastreabilidade.md) |
| Checklists / formulários + foto + assinatura | `field_form_templates`, canvas assinatura | idem |
| Despesas com comprovante | `field_expenses` + API mobile | idem |
| Despacho: calendário, PATCH, mapa, GPS equipe | `FieldDispatchMap`, `FieldGpsService`, canal `field.dispatch` | idem |
| Chamados + SLA + Kanban | `Operation/Tickets` + `sla_policies` | RF-TKT em [03](03-requisitos-funcionais.md) |
| Conversão chamado → O.S. | RF-TKT-08 | idem |
| Equipamentos + QR | módulo `equipments`, `field.assets.qr` | `FieldModuleRegistry` |
| Tracking público + link | `/public/field/{token}` + `/status` | `routes/web.php` |
| App gestor (cockpit, mapa, calendário) | `field-manager` F7 | doc 19 |
| Preventiva genérica | `field_recurrences` + `field:process-recurrences` | `FieldRecurrenceService` |
| Habilidades (básico) | `field_skills` + JSON em técnico/tipo | migration field service |
| Relatórios operacionais | catálogo `campo.*` | `ReportCatalog` |
| IA consultiva | `QueryFieldVisitsTool` | cockpit IA |

---

## Lacunas: o que a Auvo tem e o LocERP não tem (ou tangencia)

Prioridade para ICP **locação + field** quando o cliente compara com Auvo Service.

### App do técnico

| # | Auvo | Gestão Hub (pós-FC + H1 Auvo, 2026-10) |
|---|------|----------------------------------------|
| 1 | Orçamento na visita (logo, aprovação, e-mail) | **Parcial:** `FieldMobileQuotationService`, lista/create/send no app (`QuotationsScreen`, `POST mobile/quotations/{id}/send`); sem logo/aprovação comercial completa |
| 2 | Vídeo e anotação em foto | **Parcial:** foto + watermark + upload ampliado; sem editor de foto / voz |
| 3 | Relatório fotográfico automático ao cliente pós-visita | **Parcial:** `FieldVisitPostCompletionService` + e-mail (`FieldVisitCompletedMail`) com tracking/rating |
| 4 | Navegação integrada (rota do dia no mapa nativo) | **Parcial:** `DayNavigationScreen` + rota do dia API; roteirização despacho web (`FieldRoutingService`) |

### Web / gestão

| # | Auvo | Gestão Hub (pós-FC + H1 Auvo, 2026-10) |
|---|------|----------------------------------------|
| 5 | Pesquisa de satisfação pós-serviço, ranking por técnico | **Parcial→OK:** `FieldVisitRating` + config `field.settings.satisfaction` + disparo pós-conclusão; ranking técnico ainda limitado |
| 6 | Relatório km rodado + valor/km + reembolso | **Parcial:** `traveled_km` + relatório `campo.km_rodado`; valor/km reembolso ainda manual |
| 7 | Despacho “técnico mais próximo” | Roteirização por técnico; sem suggest assign |
| 8 | Motivos de pausa + analytics | **Parcial:** catálogo `GET mobile/pause-reasons`; analytics pendente |
| 9 | Baixa peça/material na OS no app | **OK (baseline):** consumo mochila + order-lines (`FieldMobileBackpackConsumeService`, sync) |
| 10 | AuvoDesk (e-mail → ticket, histórico e-mail) | Kanban interno; sem ingestão e-mail/WhatsApp |

## Auvo Mobile REA 2.6.1 (referência)

Auditoria funcional completa (139 telas MAUI) vs web + `field-technician` + `field-manager`: [`24-auvo-mobile-paridade.md`](24-auvo-mobile-paridade.md). **Fatura mobile** (AUVO-M17–19): decisão ERP web — ver [10 — Decisão fatura mobile Auvo](10-premissas-e-decisoes-pendentes.md#decisão-fatura-mobile-auvo).

### Central do cliente

| # | Auvo | LocERP hoje |
|---|------|-------------|
| 11 | Portal rico (marca, orçamento, faturas, relatórios) | `CustomerDashboard` mínimo; módulo `customer_area` default false |

### PMOC

| # | Auvo | LocERP hoje |
|---|------|-------------|
| 12 | Modelos por norma, cronograma anual, laudo fiscalização | Import CSV PMOC + recorrências genéricas |

### Auvo OPS + Jonas IA (enterprise — H3 sob demanda)

| # | Capacidade | LocERP |
|---|------------|--------|
| 13 | CMMS (MTTR, MTBF, criticidade, preventiva por condição) | Ativos ERP + histórico field |
| 14 | Turnos, escalas, certificação com validade | Ausências; skills sem validade |
| 15 | SRM / terceiros na mesma régua | Fornecedor ERP; sem execução field terceiro |
| 16 | Jonas IA (despacho, manual no app, validação foto) | Query visitas; sem orquestração |
| 17 | Chamado por QR, anti-duplicata, WhatsApp | QR ficha; sem abertura chamado por QR |
| 18 | Roteirização multi-técnico avançada | Flag `routing_advanced`; só `optimizeSimple` |

### Go-to-market

| # | Auvo | LocERP |
|---|------|--------|
| 19 | Apps publicados; integração **para** ERP | **É** o ERP; API Onda 6 |

---

## Vantagens LocERP (não são gaps a fechar)

| Área | LocERP | Auvo |
|------|--------|------|
| Locação operacional | Reserva → envio → retorno → vistoria | Não |
| Documentos comerciais STI | Negociação, proposta, locação, venda, compra, O.S. | Orçamento/OS FSM |
| Financeiro / fiscal | CR/CP, NF-e, NFS-e, NFC-e, A1 | Integração externa |
| Estoque ERP | Movimentação venda/locação, depósitos | Estoque field simplificado |
| Chamado ↔ locação | RF-TKT-02 | Chamado genérico |
| Multi-tenant + billing Field | Licenças F8 | Modelo Auvo |
| UX | Workspace tabs, TQL, cockpit multi-domínio | Cinco telas FSM |
| Realtime | Soketi tenant-scoped | — |

**Prioridade estratégica (ICP locação + field):** reforçar **chamado ↔ locação ↔ O.S. ↔ envio** antes de copiar OPS inteiro.

---

## Paridade incompleta (já existe, atrás da Auvo)

| Item LocERP | Gap vs Auvo |
|-------------|-------------|
| Área do cliente | Faturas, docs, branding, orçamento |
| PMOC / planos | Normas, laudo compliance |
| Roteirização | Multi-equipe, km report |
| Estoque field | Baixa na visita + custo na OS |
| Habilidades | Validade, match despacho |
| Templates PDF O.S. | Entrega automática + aceite |
| Relatórios `campo.*` | Pacote produtividade + km + satisfação |
| Apps F7 | Store, onboarding |
| IA | Copiloto técnico / sugestão despacho |

---

## Matriz web × app

| Funcionalidade | Auvo web | Auvo app | LocERP web | LocERP app |
|----------------|----------|----------|------------|------------|
| Agenda + mapa despacho | Sim | Agenda dia | Sim | Gestor sim; técnico mapa dia |
| Offline execução | — | Sim | — | Sim |
| Checklist + assinatura | Config | Sim | Sim | Sim |
| Fotos | Sim | Sim | Sim | Sim |
| Vídeo evidência | Sim | Sim | Não | Não |
| Orçamento campo | Sim | Sim | ERP only | Não |
| Satisfação cliente | Sim | Dispara pós | Não | Não |
| Km / reembolso | Relatório | Tracking | GPS raw | GPS batch |
| PMOC normativo | Sim | Sim | Parcial | Parcial |
| Central cliente | Rica | — | Básica | Link tracking |
| Locação / aluguel | Não | Não | Sim | Não |
| ERP fiscal/financeiro | Integra | — | Sim | — |

---

## Horizontes de backlog

Detalhamento de épicos e IDs: [08 — Backlog](08-backlog.md#épico-field--paridade-auvo-pós-f9).

| Horizonte | Foco | Quando (ICP locação + field) |
|-----------|------|------------------------------|
| **H1** | Paridade Auvo Service (retenção) | Próximo ciclo Field pós-F9 |
| **H2** | Portal cliente (títulos + docs ERP) | Após H1 ou paralelo se módulo `customer_area` vendido |
| **H3** | OPS-like (CMMS, turnos, SRM, Jonas) | Somente demanda explícita facilities/industrial |

---

## Manutenção deste documento

Revisar quando: Auvo lançar funcionalidade relevante; LocERP fechar item de H1–H3; ou mudar ICP em [10](10-premissas-e-decisoes-pendentes.md).
