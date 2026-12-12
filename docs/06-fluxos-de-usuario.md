# Fluxos de usuário

Jornadas principais do Gestão Hub. O padrão atual de **locação** é o formulário enxuto `RentalQuickForm` (cliente → produtos → período → salvar) com **painel da locação** como centro de comando e próxima ação óbvia — não o wizard legado de 22 etapas (`RentalWizardForm`, arquivado).

Todos os wizards legados suportam: salvar rascunho, voltar etapas, resumo antes de confirmar e exibição de impactos financeiro, fiscal e operacional quando aplicável.

---

## Wizards obrigatórios

| Wizard | Etapas principais | Onda |
|--------|-------------------|------|
| Novo parceiro (lead mínimo) | Identificação mínima → enriquecimento opcional | 1 |
| Nova negociação | Parceiro → produtos → período → observações | 2 |
| Nova proposta | A partir de negociação → preço → validade | 2 |
| **Nova locação** | 22 etapas (detalhe abaixo) | 2 |
| Renovação | Contrato → novo prazo → disponibilidade → aditivo | 3 |
| Separação | Itens → bens S/N → checklist | 3 |
| Envio | Alocação → transporte → confirmação | 3 |
| Retorno | Itens → vistoria → destino | 3 |
| Faturamento | Ciclo → revisão → título/fiscal | 4 |
| Baixa financeira | Título → valor → forma pagamento | 5 |
| Configuração impostos | Regime → operação → simulador | 1 |

---

## Wizard de locação — visão geral (22 etapas)

Nem todas as etapas são obrigatórias; o tenant configura quais exigir.

| # | Etapa | Descrição |
|---|-------|-----------|
| 1 | Identificação do parceiro | Selecionar parceiro existente ou criar lead mínimo |
| 2 | Período da locação | Data início/fim ou duração |
| 3 | Recorrência | Ciclos ≤30 dias se vigência >30 dias |
| 4 | Local de uso | Onde o bem será utilizado |
| 5 | Local de entrega | Endereço de entrega |
| 6 | Local de retorno | Endereço de devolução (pode diferir) |
| 7 | Seleção de produtos | Respeitando modo de controle |
| 8 | Quantidades | Por produto |
| 9 | Consulta de disponibilidade | Confirmada / projetada / risco — separadas |
| 10 | Reserva | Provisória ou confirmada |
| 11 | Alocação | Opcional: genérica ou específica (S/N) |
| 12 | Formação de preço | Simulação transparente + impostos estimados |
| 13 | Serviços adicionais | Itens de serviço complementares |
| 14 | Garantias | Condições de garantia |
| 15 | Caução | Valor e forma |
| 16 | Dados de faturamento | Endereço e dados fiscais |
| 17 | Condições financeiras | Parcelamento, vencimentos |
| 18 | Revisão | Resumo com impactos financeiro/fiscal/operacional |
| 19 | Aprovação | Se política do tenant exigir |
| 20 | Geração do contrato | Word → PDF |
| 21 | Assinatura | Envio para assinatura eletrônica |
| 22 | Preparação do envio | Cria separação pendente |

---

## Fluxo feliz — locação seriada

```mermaid
flowchart LR
    A[Lead/Parceiro] --> B[Wizard locação]
    B --> C[Reserva confirmada]
    C --> D[Contrato assinado]
    D --> E[Separação]
    E --> F[Envio]
    F --> G[Em posse]
    G --> H[Retorno]
    H --> I[Vistoria]
    I --> J[Disponível]
    D --> K[Ciclos cobrança]
    K --> L[Faturamento]
    L --> M[Título financeiro]
```

---

## Fluxos complementares

### Lead mínimo → contrato (CA-01)

Lead com dados mínimos → wizard locação → contrato → assinatura → reserva → operação.

### Renovação (CA-05)

Contrato vigente → wizard renovação → verificar disponibilidade → termo aditivo → novos ciclos sem duplicar histórico.

### Retorno com dano (CA-08)

Retorno → vistoria reprovada → registro de dano → cobrança adicional + manutenção → liberação após conclusão.

### Baixa financeira (CA-06)

Título aberto → baixa parcial → saldo remanescente → estorno com motivo → auditoria.

---

## Navegação multitarefa

Itens do menu lateral abrem **abas de workspace** no topo. O usuário pode manter Cockpit, locação em andamento e parceiro abertos simultaneamente, alternando sem perder contexto.

Detalhes de telas: [07 — Mapa de telas](07-mapa-de-telas.md).
