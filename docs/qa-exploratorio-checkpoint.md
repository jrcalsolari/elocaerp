# Checkpoint do ciclo QA ⇄ Dev (retomada após queda por limite de créditos)

Este arquivo guarda **onde o trabalho está agora**. O histórico completo (achados, detalhes e rodadas) fica no livro [qa-exploratorio-comercial-operacao.md](qa-exploratorio-comercial-operacao.md).

## Protocolo (vale para todo agente QA ou Dev)

1. **Ao começar:** leia este arquivo inteiro antes de qualquer ação. Se a seção "Rodada em andamento" tiver passos `[ ]` de uma rodada igual à sua, você está **retomando**: continue do primeiro passo não marcado. Não refaça os passos `[x]` e confira os dados de teste listados antes de criar novos.
2. **Ao assumir:** preencha a seção "Rodada em andamento" com o seu papel, a rodada, a hora e a lista de passos (checklist `[ ]`).
3. **A cada passo concluído:** marque `[x]` com uma nota curta (resultado e IDs criados). Faça isso **imediatamente**, antes de seguir: se os créditos acabarem no passo seguinte, nada se perde.
4. **Dados de teste:** registre em "Dados de teste vivos" todo documento, bem, caixa ou título criado, com o estado e se precisa de limpeza.
5. **Achados:** registre o achado no livro na hora (linha do catálogo + detalhe), não só nas notas. Aqui, anote só o ID.
6. **Ao terminar:** mova o resumo para "Últimas rodadas concluídas" (uma linha), limpe "Rodada em andamento" e atualize "Próximo passo".
7. **Orquestrador:** ao retomar depois de uma queda, leia este arquivo e relance o agente do papel indicado em "Rodada em andamento", com a instrução "retome do checkpoint".

## Estado do ambiente (conferir ao retomar)

- App: `http://demo.localhost`, login `admin@gestaohub.test` / `password`.
  - **Teste rápido:** login 302 → /dashboard e `/operation/sales` 200.
  - **Se o PHP der segfault (exit 139 no container `locerp-laravel.test-1`):** procure ciclo de injeção ou recursão em código recente (caso de 14/12: BranchService ↔ FiscalEmissionReadinessService ↔ CompanyOnboardingService).
- Navegador: Chrome headless com CDP em `:9222`. Driver em `/tmp/claude-1000/s/351761575249/scratchpad/qa-browser/qa.mjs`; o perfil já está logado.
- MySQL: se cair, rode só `docker start locerp-mysql-1`.
- Fiscal:
  - Emissão **só** pela filial Lopes e Oliveira (`01a215c2-e2cf-71ff-8e85-b1261d701ae3`).
  - Confira `fiscal_environment = homologation` antes de cada transmissão.
  - Próxima NF-e: série 1, nº 8004.
  - NFC-e: série 1, ligada por filial (`branches.nfce_emission_enabled`, QA2-DEC-001). **Ligada só na Lopes e Oliveira** (R11); próxima NFC-e nº 8003 (8000 e 8001 autorizadas na R11; 8002 na R12).
- Máquina com pouca memória e disco em 98%: **um agente por vez** e uma suíte de testes por vez.

## Rodada em andamento

- **Dev R12** (Dev, iniciada 2026-12-14 ~21:00). Testes em `tests/Feature/Commercial/CommercialQaRound12RegressionTest.php`.
  - [ ] FIN-012
  - [ ] COM-079
  - [ ] COM-080
  - [ ] COM-078
  - [ ] FIN-013
  - [ ] COM-077
  - [ ] docs/04
  - [ ] Pint, build e checks
  - [ ] suíte completa
  - [ ] livro (`pronto p/ reteste` + linha "Dev R12") e checkpoint

## Dados de teste vivos

- **QA R12 (2026-12-14):** sessão CX03 `01a276b9-3a5e-…` aberta 19:43 com R$ 100 e **fechada** 19:49 (120/120). **VEN-70** (CX03, FUR-IMP 55, Cheque 35 + Dinheiro 30, troco 10) → NFC-e **8002 autorizada** (chave 35261250355890000122650010000080021422671612) · evidência QA2-COM-076/077, não limpar; título Cheque 35 em aberto. Sessão CX01 `01a276bf-9886-…` aberta 19:49 (100) e **fechada** com 100 contra 155 (−55, QA2-FIN-012, sem lançar no financeiro). **VEN-71** (CX01, Dinheiro 55) + **DEV-10** (reembolso Dinheiro 55 pago, sem caixa) · evidência QA2-FIN-012, não limpar.
- **QA R12 lote B:** LOC-32 (Matriz, Concreto Pro, PON-MOV 1 → PAT-0066, 20/12/2026–28/02/2027, R$ 182) aprovada → assinada → reservada → **enviada 14/12** (Ativo; ciclos 30+30+11 intactos no modelo contrato). **Configuração alterada pela tela às 20:04:05: "Período cobrado" = saída até volta** (padrão "datas do contrato": **restaurar no fim**). O salvar gravou também `rental.asset_selection.*` = false e `operation.rental_return.*` = off/all (valores padrão). **LOC-33** (Matriz, Concreto Pro, PON-MOV 1 → PAT-0067 + ESC-4M 2, 16/12/2026–15/02/2027, R$ 189) aprovada → assinada → reservada → enviada 14/12 (ciclos refeitos 14/12–12/01 91,45; 13/01–11/02 91,45; 12/02–15/02 12,20) → retorno parcial 1 ESC-4M (ciclos iguais) → **ciclo 1 faturado** (título 91,45 aberto, FAT-1 emitida, NFS-e rascunho, nada transmitido). Renovações: LOC-33 estender até 20/02 (R$ 204,24) e aditivo nº 1 até 25/02 (R$ 224,24); LOC-32 aditivo nº 1 até 05/03 (R$ 194,82, ciclos refeitos pelo modelo saída até volta). **LOC-34** (bloqueadora PON-MOV 16–20/02) **cancelada** com "QA2 limpeza". Modo de renovação: aditivo 20:15:51 → **restaurado "estender" 20:17:41**. LOC-33 retorno final 14/12 → Finalizado, só o ciclo 1 faturado (91,45) ficou; LOC-32 retorno antecipado 14/12 → Finalizado, 1 ciclo 14/12–14/12 R$ 2,56 pendente faturável. **Período cobrado restaurado "datas do contrato" às 20:19:57.** **LOC-35** (Matriz, Concreto Pro, ESC-4M 1, 14/12/2026–20/01/2027, R$ 3,50) criada → … → enviada e devolvida 14/12 → Finalizado, 2 ciclos pendentes (2,76 + 0,74).
- **QA R11 (2026-12-14):** Lopes e Oliveira com NFC-e **ligada** pela tela (09:08:32), fica ligada. Sessão do CX03 `01a27475-…` aberta 09:09 com R$ 100 e fechada 09:16. **VEN-66** (PDV CX03, FUR-IMP 55, Dinheiro 70/troco 15) → NFC-e **8000 autorizada** (chave 35261250355890000122650010000080001167986205, prot. 13526000031825747) · evidência, não limpar. **VEN-67** (CX03, Cheque 35 + Dinheiro 30, troco 10) → NFC-e **8001 autorizada** (chave 35261250355890000122650010000080011425950035, prot. 13526000031825901) · evidência (QA2-COM-076). Título Cheque 35 em aberto. Sessões CX03 `01a27475-…` (195/195) e CX01 `01a2747c-4702-…` (155/100, −55 do QA2-FIN-012) **fechadas**. **VEN-68** (CX01, Dinheiro 55, sem NFC-e) e **DEV-8** (reembolso Dinheiro 55 pago, parceiro AO CONSUMIDOR) · evidência do QA2-FIN-012. **VEN-69** (Matriz, PAT-0061, Boleto 2×190) e **DEV-9** usadas nos retestes 1b/1d/1e: DEV-9 e VEN-69 **canceladas** com motivo (baixa de teste estornada); PAT-0061 `available`. **LOC-30** (Matriz, Concreto Pro, 1 PON-MOV 14–20/12, com snapshot do cliente) **Finalizado** · evidência do QA2-COM-071. **LOC-31** (vencedora dos 3 POST do COM-070) **cancelada** com "QA2 limpeza". **Parceiro Concreto Pro Ltda renomeado** para "Concreto Pro Ltda QA2 R11 renomeado" às 09:30:45 (COM-071) → **restaurado** pela tela às 09:31:39 ("Concreto Pro Ltda").
- **Dev lote B:** nenhum dado do demo alterado; ciclos antigos não migrados (locações encerradas agora têm o ciclo pendente faturável, valor antigo).
- **Dev R10-A:** nenhum dado do demo alterado (só o dono da pasta de testes `storage/tenantdemo/framework/testing/disks/*` corrigido para `sail`). Locações aprovadas antes do R10-A (ex.: LOC-24) não têm snapshot do cliente: o reteste do QA2-COM-071 precisa de locação nova aprovada.
- **VEN-52:** finalizada, NF-e 8001 autorizada, 3 títulos. É evidência dos QA2-COM-057/058.
- **VEN-54:** finalizada, NF-e 8003 autorizada, 3 boletos em aberto (36,67 + 36,67 + 36,66). É evidência dos QA2-COM-062 e QA2-FIN-008. Não limpar.
- **VEN-61, 62, 63, 64:** vendas do PDV com recebimento. Para cancelar, é preciso estornar a baixa antes.
- **"Caixa 03 — Lopes e Oliveira" (CX03):** caixa do PDV, depósito LOP-01.
- **Locações da Rodada 10 (LOC-24 a LOC-29):** veja as notas da Rodada 10 no livro. Algumas ficaram como evidência dos achados da Onda 3.

## Próximo passo (depois da rodada em andamento)

1. **Onda 4 — Logística (W4-RES, ENV, RET, VIS).**
2. Agente Dev (um agente por vez, a ordem fica com o orquestrador): corrigir os abertos da R12 — QA2-FIN-012 (reaberto: `pdv_session_id` nulo no form da devolução), QA2-COM-079 (P1, retorno parcial), QA2-COM-078, 080, QA2-FIN-013 (P2) e QA2-COM-077 (P3) — e depois o QA retesta. QA2-COM-075 segue em backlog. Levar ao usuário as observações de negócio da R12 (cobrança trimestral/anual e antecipada; ver notas da rodada 12).
3. **Lote C (Dev, depois do Dev R12 e antes da Onda 4):** decisão do usuário de 2026-12-14. A cobrança da locação passa a ter:
   - **momento configurável:** pós-pago, que é o atual e vence depois do período, ou **antecipado**, que vence no início do período;
   - **periodicidade configurável:** **mensal, trimestral ou anual**.
   - As duas opções têm padrão da empresa, podem ser trocadas no contrato e ficam congeladas no contrato (padrão do QA2-COM-080).
   - O pro rata vale para períodos incompletos e para o retorno.
   - A regra RN-REC-01 (ciclos de até 30 dias) deve ser revista em docs/04: a periodicidade escolhida define o tamanho do ciclo.
   - No antecipado, o retorno antes do fim gera abatimento ou crédito (mesma lógica do QA2-COM-078).
   - Depois, o QA retesta.
4. **Ondas 5 a 7** (O.S./estoque/compras, chamados/SLA, financeiro/fiscal) e **Onda 8** (regressão completa), seguidas do CI final.

## Últimas rodadas concluídas

| Rodada | Papel | Resultado |
|---|---|---|
| R12 | QA | Fechados QA2-COM-067, 068, 069, 072, 074, 076 (NFC-e 8002 autorizada em homologação, Lopes/CX03); QA2-FIN-012 reaberto; novos QA2-COM-077 (P3), 078 (P2), 079 (P1), 080 (P2), QA2-FIN-013 (P2); configurações de locação restauradas aos padrões; Onda 3 não encerrada |
| Dev lote B | Dev | QA2-COM-067, 068, 069, 072, 074 → `pronto p/ reteste` (ciclos ≤ 30 dias com pro rata, cobrança configurável contrato/saída→volta, recálculo no envio/retorno, encerrada faturável, renovação estender/aditivo); 075 → backlog; 11 testes novos (RentalBillingLotBTest); suíte: só as 5 falhas conhecidas; Pint, build e checks ok |
| Dev R11 | Dev | QA2-COM-076 (`pag` da NFC-e com formas reais + `vTroco`) e QA2-FIN-012 (devolução do PDV na sessão do caixa) → `pronto p/ reteste`; 7 testes novos (Round11); suíte: só as 5 falhas conhecidas; Pint, build e checks ok |
| R11 | QA | 12 do Dev R10-A + QA2-DEC-001 fechados; NFC-e 8000 e 8001 autorizadas em homologação (Lopes, CX03); novos QA2-COM-076 (P1) e QA2-FIN-012 (P1); limpeza feita |
| Dev R10-A | Dev | Lote A corrigido: QA2-COM-065, 066, 070, 071, 073; QA2-FIN-010, 011; QA2-X-026 a 030 → `pronto p/ reteste`. NFC-e por filial verificada (migration no demo, testes verdes, build ok). Suíte: só falhas conhecidas |
| R10 | QA | Onda 3 (locação) explorada: QA2-COM-067 a 075, QA2-X-028 a 031 |
| Dev NFC-e | Dev | NFC-e por filial implementada (QA2-DEC-001, `pronto p/ reteste`). O agente caiu antes de ver a suíte completa |
| R9 | QA | 11 retestes do Dev R8 fechados; QA2-COM-065, 066, QA2-FIN-010, 011, QA2-X-026, 027 |
