# Gestão Hub — Documentação Funcional

Especificação autônoma do Gestão Hub, ERP de locação UX-first multi-tenant. Linguagem do produto; rastreabilidade por IDs `RF-xxx`, `RN-xxx` e `CA-xxx`.

## Índice

| Documento | Conteúdo |
|-----------|----------|
| [01 — Visão do produto](01-visao-do-produto.md) | Visão, público-alvo, escopo e princípios |
| [02 — Glossário do domínio](02-glossario-do-dominio.md) | Termos e conceitos unificados |
| [03 — Requisitos funcionais](03-requisitos-funcionais.md) | Catálogo RF por módulo (MT, PAR, ERP, GC) |
| [04 — Regras de negócio](04-regras-de-negocio.md) | Regras RN por domínio |
| [05 — Estados e transições](05-estados-e-transicoes.md) | Máquinas de estado das entidades |
| [06 — Fluxos de usuário](06-fluxos-de-usuario.md) | Wizards e jornadas principais |
| [07 — Mapa de telas](07-mapa-de-telas.md) | Sidebar, abas de workspace e módulos |
| [08 — Backlog](08-backlog.md) | Épicos e dependências por onda |
| [09 — Cenários de aceite](09-cenarios-de-aceite.md) | 25 cenários CA (Given/When/Then) |
| [10 — Premissas e decisões](10-premissas-e-decisoes-pendentes.md) | Premissas obrigatórias e decisões resolvidas |
| [11 — Matriz de rastreabilidade](11-matriz-de-rastreabilidade.md) | RF ↔ RN ↔ Tela ↔ Teste |
| [12 — Roadmap funcional](12-roadmap-funcional.md) | Entregas em 7 ondas |
| [13 — Matriz paridade ERP baseline](13-matriz-paridade-gestaoclick.md) | Checklist RF-GC-01 a RF-GC-32 |
| [15 — Matriz fiscal brasileira](15-matriz-fiscal-brasileira.md) | Operações, setor público, IBS/CBS, ordem de cálculo |
| [16 — Comentários de schema](16-schema-comentarios-banco.md) | COLUMN_COMMENT nas bases tenant para introspecção IA |
| [17 — Guia de implementação (agentes)](17-guia-implementacao-agentes.md) | **Canônico para IA:** abas, modais, rotas, tabelas unificadas, checklist de feature |
| [18 — Field Service](18-field-service.md) | Módulo serviços de campo (entidades, superfícies) |
| [19 — Rastreabilidade Field](19-field-rastreabilidade.md) | RF Field F0–F9 ↔ código |
| [20 — Benchmark Auvo](20-benchmark-auvo.md) | Paridade e lacunas vs Auvo (web + apps); horizontes H1–H3 |
| [21 — Field Control (inventário)](21-fieldcontrol-funcionalidades.md) | Funcionalidades FC (recovery) — `FC-DOM-###` |
| [22 — Field Control × LocERP](22-fieldcontrol-vs-locerp-funcional.md) | Comparação funcional full-stack — `CMP-###` |
| [23 — Paridade FC (implementação)](23-paridade-fieldcontrol-implementacao.md) | Ondas F10–F15, GAPs e código entregue (fonte recovery) |
| [24 — Paridade Auvo Mobile](24-auvo-mobile-paridade.md) | Matriz AUVO-M × GH (web + apps); H1 e decisão fatura mobile |
| [25 — Roteirização Field](25-field-routing.md) | OSRM TSP, VROOM advanced, wizard web, APIs e Sail |

## Convenções

- **RF-xxx** — requisito funcional
- **RN-xxx** — regra de negócio
- **CA-xxx** — cenário de aceite
- **Onda N** — fase de entrega (0 a 7)
- Prioridade: **P0** = entrega na onda indicada; **P1/P2** = ondas posteriores ou parcial

## Onda 0 — escopo atual

Bootstrap técnico e UX base: multi-tenancy, AppShell com abas de workspace, filtros TQL, Cockpit inicial e listagem de parceiros.
