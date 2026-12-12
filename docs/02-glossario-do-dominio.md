# Glossário do domínio

Termos que governam código, telas e regras do Gestão Hub.

## Entidades principais

| Termo | Definição |
|-------|-----------|
| **Tenant** | Empresa cliente do Gestão Hub; dados isolados em banco próprio |
| **Filial** | Unidade organizacional do tenant (CNPJ, endereço, numerações) |
| **Depósito / Local** | Onde bens e quantidades ficam fisicamente armazenados |
| **Parceiro** | Pessoa ou empresa unificada; pode ter papéis simultâneos (lead, cliente, fornecedor, transportadora, funcionário, vendedor) |
| **Lead** | Parceiro incompleto com papel lead; cadastro mínimo (nome ou telefone ou e-mail) |
| **Produto** | Item negociável; possui modo de controle e regras de estoque/disponibilidade |
| **Bem seriado** | Unidade física individual (número de série, patrimônio, medidores) |
| **Documento comercial (pedido)** | Intenção comercial pré-faturamento: negociação, proposta, orçamento, locação, venda, compra, O.S., **chamado**, cotação de compra — discriminados por `type` em `commercial_documents` |
| **Visita de campo** | Execução agendada de uma O.S. no local do cliente; registro em `field_visits`, situações em `status_definitions` (`entity_type=field_visit`) |
| **Colaborador de campo** | Funcionário (`partners.is_employee`) com extensão `field_technicians` (licença, habilidades); não duplica cadastro de parceiro |
| **Movimento operacional** | Envio ou retorno físico unificado em `operational_movements` (`type`: shipment \| return) |
| **Compromisso operacional** | Reserva, alocação, separação ou envio — mesmo registro evolutivo |
| **Locação** | Documento comercial que formaliza aluguel de produtos/bens por período |
| **Contrato** | Documento assinado com snapshot imutável dos termos comerciais |
| **Ciclo de cobrança** | Período de faturamento recorrente (máximo 30 dias por ciclo) |
| **Título financeiro** | Conta a pagar ou receber (`financial_titles`); vinculado a `fiscal_document_id` quando originado de faturamento |
| **Documento fiscal** | Registro unificado em `fiscal_documents` por `type`: fatura de locação, NFS-e, NF-e, NFC-e ou NF de compra |
| **Fatura de locação** | Tipo `rental_invoice` em `fiscal_documents`; documento comercial rico (contrato, período, bens); não substitui NFS-e |

## Locação seriada vs quantitativa

O Gestão Hub suporta **ambos os modos** — frequentemente na **mesma locação**:

| Modo | Controle | Exemplo | Locação |
|------|----------|---------|---------|
| **Seriado** | Cada unidade física (`assets`) com nº série/patrimônio | Betoneira #BET-400-001 | Aluga **a unidade**; série definida no envio |
| **Quantitativo c/ estoque** | Saldo por depósito (`stock_balances`) | 200 cadeiras | Aluga **quantidade**; envio/retorno parcial |
| **Quantitativo s/ estoque** | Só contrato, sem saldo fictício | Taxa de montagem | Cobrança sem inventário físico |

**Regras:** item contratado ≠ alocado ≠ enviado ≠ retornado; envio pode misturar seriado + quantitativo; disponibilidade confirmada ≠ projetada ≠ em risco.

## Disponibilidade e estoque

| Termo | Definição |
|-------|-----------|
| **Estoque físico** | Quantidade ou unidades existentes em depósito |
| **Disponível para promessa** | Quantidade/unidades que podem ser reservadas para período futuro |
| **Disponibilidade confirmada** | Garantia operacional — compromisso já validado |
| **Disponibilidade projetada** | Estimativa baseada em retornos previstos e reservas |
| **Disponibilidade em risco** | Conflito ou retorno atrasado que pode impedir cumprimento |
| **Em posse do cliente** | Bens/quantidades entregues e ainda não retornados |
| **Produto sem estoque controlado** | Controla contratado/enviado/retornado sem saldo físico; não exibe disponibilidade fictícia |

> **Regra de ouro:** nunca misturar na interface disponibilidade confirmada, projetada e em risco.

## Saldos operacionais

Distinção obrigatória entre:

- **Contratado** — quantidade acordada no documento comercial
- **Reservado** — comprometido para período, ainda não alocado
- **Alocado** — bem ou quantidade designados (genérico ou específico)
- **Separado** — preparado para expedição
- **Enviado** — saiu do depósito
- **Retornado** — recebido de volta
- **Em posse** — com o cliente no período de uso

## Recorrência vs renovação

| Termo | Definição |
|-------|-----------|
| **Recorrência** | Cobrança em ciclos (≤30 dias) quando vigência >30 dias; gera programação financeira |
| **Renovação** | Prorrogação de vigência de contrato ativo; pode gerar termo aditivo; não sobrescreve contrato assinado |

## Cobrança

| Termo | Definição |
|-------|-----------|
| **Início de cobrança** | Evento configurável: assinatura, envio ou entrega |
| **Término de cobrança** | Evento configurável: fim vigência, coleta, retorno ou vistoria aprovada |
| **Retorno previsto** | Data planejada de devolução |
| **Retorno efetivo** | Data real de recebimento; indisponível até liberação (vistoria, preparação) |

## Modos de controle de produto

1. **Seriado** — unidade por número de série
2. **Quantitativo com estoque** — quantidade por local
3. **Quantitativo sem estoque** — contrato/envio/retorno sem saldo físico
4. **Serviço** — sem movimentação física
5. **Imóvel** — locação de espaço
6. **Kit** — composição de itens para conferência

## Produto híbrido (venda + locação)

Um mesmo SKU pode habilitar **locação** (`rental_enabled`) e **venda** (`sale_enabled`) simultaneamente quando `control_mode = serialized`:

| Pool | Onde vive | Uso |
|------|-----------|-----|
| **Estoque de venda** | `stock_balances` | Venda quantitativa (unidades novas para revenda) |
| **Frota de locação** | `assets` (bens seriados) | Locação, envio/retorno, venda de bem usado (`available → sold`) |

A UI **nunca soma** os dois pools em um único número. Posição exibe `Venda: N · Locação: M`.

Movimentações físicas de ambos os pools registram em **`stock_movements`** com `track = sale | rental`.

Depósito/filial do bem só editáveis no cadastro **antes da primeira movimentação**; depois, apenas **transferência** (bem `available`).

## Fiscal

| Termo | Definição |
|-------|-----------|
| **Grupo de tributação** | Conjunto de regras fiscais (ICMS, IPI, PIS, COFINS, ISS, retenções, IBS/CBS) |
| **Natureza de operação** | Classificação da operação comercial para emissão fiscal |
| **Atividade de serviço** | Código e alíquota ISS por tipo de serviço prestado |

## Operações físicas

| Termo | Definição |
|-------|-----------|
| **Separação** | Preparação de itens para envio (checklist, fotos, S/N) |
| **Envio** | Movimento operacional (`type=shipment`); saída física, parcial ou mista |
| **Retorno** | Movimento operacional (`type=return`); recebimento, pode apontar ao envio via `parent_id` |
| **Vistoria** | Inspeção na saída e/ou retorno; aprova/reprova liberação |
| **Substituição** | Troca de bem ou quantidade durante vigência |
| **Manutenção** | Bloqueia disponibilidade até conclusão |
| **Chamado** | Documento comercial `type=ticket` (número `CH-`); demanda de atendimento (quebra, troca, visita, dúvida, cobrança) distinta da O.S. |
| **Ocorrência (chamado)** | Entrada tipada na timeline do chamado (`ticket_occurrences`); pode ser comentário, mudança de situação, atribuição, SLA, O.S. gerada, etc. |
| **SLA (chamado)** | Prazos de primeira resposta e resolução calculados em **hora útil** da filial do chamado, conforme política e prioridade |
| **Janela de atendimento** | Grade semanal + feriados + timezone da filial; define minutos úteis para SLA (ou 24/7) |
| **Time-in-status** | Tempo acumulado por situação do chamado (`ticket_stage_intervals`); base para diagnóstico operacional e pausa de SLA em `waiting` |

## Atendimentos (chamados)

| Termo | Definição |
|-------|-----------|
| **Política de SLA** | Cadastro tenant (`sla_policies`) com metas por prioridade e flag `use_business_hours` |
| **Detalhe do chamado** | Overlay 1:1 (`ticket_details`): categoria, prioridade, canal, responsável, due dates, marcos de resposta/resolução |
| **Canal** | Origem da demanda: interno, portal (futuro), telefone, e-mail |
| **Anexo de abertura** | Arquivo no documento comercial (`collection=opening`) enviado no mesmo POST do create |
| **Anexo de ocorrência** | Arquivo vinculado à ocorrência; visível na galeria unificada do chamado |
| **Conversão chamado → O.S.** | Gera filho `type=service_order` com `parent_id` = chamado; **não** encerra o chamado |

Chamado e O.S. são tipos diferentes do mesmo pedido: chamado = demanda; O.S. = trabalho de campo do técnico.

## UX

| Termo | Definição |
|-------|-----------|
| **Aba de workspace** | Aba no topo da tela; cada item do menu abre ou foca uma aba |
| **TQL** | Linguagem de filtros campo a campo (campo + operador + valor) |
| **Visualização salva** | Conjunto de filtros, colunas e ordenação persistidos por usuário |
