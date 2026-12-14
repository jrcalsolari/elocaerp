# Estados e transições

Máquinas de estado implementadas em `StateMachines` + enums. Transições validadas no service layer.

---

## Parceiro

| Estado | Descrição |
|--------|-----------|
| rascunho | Cadastro incompleto |
| ativo | Disponível para uso |
| inativo | Bloqueado para novos documentos |
| merged | Fundido em outro registro (referência) |

**Transições:** rascunho → ativo | inativo; ativo ↔ inativo; qualquer → merged (merge).

---

## Comercial

### Negociação

rascunho → aberta → em análise → proposta enviada → ganha | perdida

### Proposta

rascunho → enviada → aceita | recusada | expirada

### Locação

rascunho → em negociação → aguardando aprovação → aprovada → aguardando assinatura → assinada → reservada → em preparação → parcialmente enviada → ativa → parcialmente retornada → em renovação → encerrada | cancelada | estornada

Renovação (Decisão de 2026-12-14, RN-REC-03/04): a ação **Renovar** (nova data de fim, valor opcional, estender ou termo aditivo conforme a configuração) mantém ou devolve a locação a **ativa**; "em renovação" não é mais escolhida à mão e só existe para destravar locações antigas (Renovar → ativa). Encerrada continua cobrando os ciclos pendentes dos dias usados (RN-REC-08).

### Contrato

elaboração → aguardando assinatura → assinado → vigente → encerrado

### Assinatura eletrônica

não enviado → enviado → parcial → assinado | recusado | expirado

---

## Recorrência

### Ciclo de cobrança

previsto → liberado → faturado → fiscal emitido → recebido | cancelado

---

## Operação

### Reserva / Alocação

não alocado → parcial → total | conflito → liberado

### Separação

não iniciada → em separação → conferida → pronta

### Envio

rascunho → planejado → em transporte → entregue | cancelado

### Retorno

agendado → recebido → em vistoria → concluído

### Vistoria

pendente → em andamento → aprovada | reprovada

### Bem seriado

disponível → reservado → alocado → com cliente → manutenção → disponível  
disponível → **vendido** (venda da frota; terminal)

Transferência de depósito/filial: somente a partir de **disponível**, via movimentação `transfer_in/out` (`track=rental`).

### Manutenção

agendada → em andamento → concluída

### Chamado (`type=ticket`)

open → in_progress → waiting → resolved → closed  
cancelled a partir de open | in_progress | waiting  
reabertura: resolved → in_progress

| Estado | Descrição |
|--------|-----------|
| open | Aberto, aguardando primeiro atendimento |
| in_progress | Em atendimento ativo |
| waiting | Aguardando cliente, peça ou terceiro (SLA de resolução pausado) |
| resolved | Solução registrada; pendente validação/encerramento |
| closed | Encerrado definitivamente |
| cancelled | Cancelado sem conclusão |

```mermaid
stateDiagram-v2
    [*] --> open
    open --> in_progress: atribuir_ou_atender
    in_progress --> waiting: aguardar_cliente_peca
    waiting --> in_progress: retomar
    in_progress --> resolved: resolver
    waiting --> resolved: resolver
    resolved --> closed: encerrar
    resolved --> in_progress: reabrir
    open --> cancelled
    in_progress --> cancelled
    waiting --> cancelled
```

**SLA:** due dates calculados em minutos úteis da filial. Badge `at_risk` quando ≤20% do prazo útil restante. Conversão para O.S. **não** altera o chamado para estado final de documento comercial.

---

## Financeiro e fiscal

### Fatura

rascunho → emitida → cancelada

### NFS-e / NFe

rascunho → pendente → autorizada | rejeitada → cancelada

### Título financeiro

previsto → aberto → parcial → liquidado | vencido | renegociado

### Baixa

registrada → estornada (via compensação)

---

## Diagrama resumido — locação ativa

```mermaid
stateDiagram-v2
    [*] --> rascunho
    rascunho --> aprovada: aprovar
    aprovada --> assinada: assinar contrato
    assinada --> reservada: confirmar reserva
    reservada --> em_preparacao: iniciar separação
    em_preparacao --> parcialmente_enviada: envio parcial
    parcialmente_enviada --> ativa: envio completo
    ativa --> parcialmente_retornada: retorno parcial
    parcialmente_retornada --> encerrada: retorno total
    ativa --> encerrada: fim vigência
    rascunho --> cancelada: cancelar
    ativa --> em_renovacao: renovar
    em_renovacao --> ativa: aditivo assinado
```

---

## Regras de transição

- Cancelamento e estorno são operações distintas (ver RN-AUD-02, RN-AUD-03)
- Transição para estado com efeito externo exige permissão e, quando aplicável, motivo
- Estados finais (encerrada, merged, estornada) não permitem retorno sem operação compensatória auditada
