# Cenários de aceite

25 cenários identificados por `CA-01` a `CA-25`. Cada um deve virar teste Feature (+ E2E prioritário) e incluir: fluxo feliz, erros, permissões, conflitos, estornos e auditoria.

Formato padrão: **Given / When / Then**.

---

## Catálogo

| CA | Título | Onda teste | RF/RN principais |
|----|--------|------------|------------------|
| CA-01 | Lead mínimo → contrato (com assinatura stub) | 4 | RF-COM-*, RF-PAR-02, RF-DOC-* |
| CA-02 | Bem seriado: reserva → separação → envio → retorno → vistoria | 3 | RF-OPE-*, RF-DSP-* |
| CA-03 | Produto quantitativo: reserva → envio parcial → retorno parcial | 3 | RF-OPE-02, 03, RN-OPE-01 |
| CA-04 | Locação 90 dias, 3 ciclos 30 dias, fluxo provisionado | 2 | RF-REC-01, RF-FIN-05 |
| CA-05 | Renovação contrato ativo | 3 | RF-REC-04, RN-REC-03 |
| CA-06 | Baixa parcial título R$10k + estorno | 5 | RF-FIN-02, 03, RN-FIN-03 |
| CA-07 | Despesa paga imediatamente | 5 | RF-FIN-04, RN-FIN-02 |
| CA-08 | Retorno com dano → cobrança → manutenção | 3 | RF-OPE-04, RN-OPE-05 |
| CA-09 | Integração ERP OAuth (stub) | 6 | RF-PLT-01, 02 |
| CA-10 | Operação via IA com confirmação | 7 | RF-IA-03, RN-IA-02 |
| CA-IA-VOZ | Assistente de voz do Cockpit: login → welcome falado; Ctrl+I → nova conversa; indicadores via tools | 7 | RF-IA-02, RF-IA-03, RN-IA-01 |
| CA-UX-BUSCA | Busca global: Ctrl+K abre palette; buscar tela/parceiro/produto; Enter abre aba (+ modal para registro); Esc fecha | 0+ | RF-UX-11 |
| CA-ELO | Tela personalizada criada, publicada e acessível no menu | 7+ | RF-ELO-01..05, RN-ELO-* |
| CA-11 | Recorrência 90d + renovação 60d sem duplicar ciclos | 5 | RF-REC-*, RN-REC-02 |
| CA-12 | Contrato sem números de série, alocação na separação | 3 | RF-COM-06, RN-COM-02 |
| CA-13 | Envio misto seriado + quantitativo | 3 | RF-OPE-02, RN-OPE-02 |
| CA-14 | Retorno parcial misto | 3 | RF-OPE-03 |
| CA-15 | Substituição durante vigência | 3 | RF-OPE-05, RN-OPE-06 |
| CA-16 | Vários retornos quantitativos (100→30→40→30) | 3 | RN-OPE-01 |
| CA-17 | Não seriado com estoque: saldo e disponibilidade | 2 | RF-DSP-01, RF-PRD-03 |
| CA-18 | Não seriado sem estoque: sem saldo fictício | 2 | RF-PRD-04, RN-DSP-03 |
| CA-19 | Calendário bem seriado, 5 unidades | 2 | RF-DSP-02 |
| CA-20 | Contrato sem bens alocados, compromisso genérico | 2 | RF-COM-06, RF-DSP-04 |
| CA-21 | Disponibilidade baseada em retorno futuro + risco | 2 | RF-DSP-06, RN-DSP-06 |
| CA-22 | Retorno atrasado afeta contrato futuro | 3 | RN-DSP-06, RN-DSP-08 |
| CA-23 | Retorno parcial quantitativo com vistoria parcial | 3 | RF-OPE-04 |
| CA-24 | Calendário multi-filial + sugestão transferência | 2 | RF-DSP-02, RF-MT-04 |
| CA-25 | Ativar controle estoque em produto histórico | 3 | RF-PRD-07, RN-PRD-02 |
| CA-26 | Produto híbrido: 10 venda + 5 locação exibidos separados | 2–3 | RF-PRD-09, RN-PRD-05 |
| CA-27 | Venda de bem `available` → `sold`; bem com cliente bloqueado | 3 | RF-PRD-07, RN-AST-03 |
| CA-28 | Depósito bloqueado após movimentação; transferência ok se available | 2–3 | RF-PRD-11, RN-AST-01..02 |
| CA-TKT-01 | Abrir chamado avulso com filial, cliente e anexo na abertura | 3 | RF-TKT-02, 03, RN-TKT-02 |
| CA-TKT-02 | Chamado vinculado a locação ativa + equipamento do contrato | 3 | RF-TKT-02, RN-TKT-07 |
| CA-TKT-03 | SLA em hora útil: prazo útil atravessa noite/fim de semana | 3 | RF-TKT-05, RN-TKT-04 |
| CA-TKT-04 | Feriado cadastrado na filial não consome minutos úteis do SLA | 3 | RF-TKT-09, RN-TKT-04 |
| CA-TKT-05 | Transição de etapas registra time-in-status e ocorrência automática | 3 | RF-TKT-06, RN-TKT-09 |
| CA-TKT-06 | Ocorrência pública marca primeira resposta | 3 | RF-TKT-04, RN-TKT-06 |
| CA-TKT-07 | Converter chamado em O.S.; chamado permanece aberto/em atendimento | 3 | RF-TKT-08, RN-TKT-11 |
| CA-TKT-08 | Segunda conversão para O.S. bloqueada | 3 | RN-TKT-11 |
| CA-TKT-09 | Galeria unificada lista anexos de abertura e de ocorrências com origem | 3 | RF-TKT-03, 04, RN-TKT-12 |

---

## Exemplo de estrutura (CA-04)

**CA-04 — Locação 90 dias, 3 ciclos 30 dias, fluxo provisionado**

- **Given** tenant configurado com recorrência e início de cobrança na assinatura
- **And** produto quantitativo com estoque disponível
- **When** usuário conclui wizard locação por 90 dias
- **Then** sistema gera 3 ciclos de 30 dias
- **And** programação financeira aparece no fluxo provisionado
- **And** histórico de ciclos não se duplica em renovação posterior (ver CA-11)

**CA-TKT-03 — SLA em hora útil da filial**

- **Given** filial com expediente seg–sex 08:00–18:00 e chamado P2 aberto segunda 17:00
- **When** política define 4h úteis para primeira resposta
- **Then** `first_response_due_at` cai na terça 11:00 (não segunda 21:00)
- **And** badges refletem estado on_track / at_risk / breached conforme minutos úteis restantes

---

## Cobertura por onda

| Onda | CAs |
|------|-----|
| 2 | CA-04, CA-17, CA-18, CA-19, CA-20, CA-21, CA-24 |
| 3 | CA-02, CA-03, CA-05, CA-08, CA-12–16, CA-22, CA-23, CA-25, **CA-TKT-01..09** |
| 4 | CA-01 |
| 5 | CA-06, CA-07, CA-11 |
| 6 | CA-09 |
| 7 | CA-10 |

---

## Rastreabilidade

Vincular cada CA a RF, RN, telas e testes em [11 — Matriz de rastreabilidade](11-matriz-de-rastreabilidade.md).

Commits e PRs referenciam IDs `CA-xxx` quando implementam ou corrigem cenários.
