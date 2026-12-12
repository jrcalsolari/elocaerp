# Mapeamento — Locação GestãoClick → Gestão Hub

Referência: [Adicionar locação — GestãoClick](https://gestaoclick.com/contratos/gestao_locacoes/locacoes/adicionar)

Formulário único em página, com faturamento na criação. O Gestão Hub mantém o schema de `commercial_documents`, `commercial_document_items`, `billing_cycles` e `metadata` JSON.

## Dados gerais

| GestãoClick | Campo / destino Gestão Hub | Obrigatório | Default | Regras |
|---|---|:---:|---|---|
| Tipo — Aluguel | `metadata.operation_type` = `rental` | Sim | `rental` | Empréstimo → `comodato` |
| Tipo — Empréstimo | `metadata.operation_type` = `comodato` | — | — | Sem cobrança recorrente automática |
| Cliente | `partner_id` + party `customer` | Sim | — | Autocomplete parceiro cliente |
| Data | `issue_date` e `start_date` | Sim | Hoje | Mesma data nos dois campos |
| Situação — Em aberto | `status` = `draft` | Sim | `draft` | Rascunho editável |
| Situação — Ativo | `status` = `active` | — | — | Criação direta sem wizard operacional |
| Situação — Finalizado | `status` = `completed` | — | — | Apenas edição posterior |
| Situação — Cancelado | `status` = `cancelled` | — | — | Apenas edição posterior |
| Vendedor | `salesperson_id` + party `salesperson` | Não | 1º representante | FK `partners.is_representative` |

## Faturamento

| GestãoClick | Campo / destino Gestão Hub | Obrigatório | Default | Regras |
|---|---|:---:|---|---|
| Próximo vencimento | `metadata.billing_next_due_date` | Sim* | +30 dias | *Obrigatório se locação (`rental`) |
| Gerar fatura (X dias antes) | `metadata.invoice_generate_days_before` | Sim* | `5` | 0, 1, 3, 5, 7, 10, 15 |
| Repetir fatura | `metadata.billing_frequency` | Sim* | `1 month` | `1 day`, `7 days`, `15 days`, `20 days`, `1 month`, `2 months`, `3 months`, `6 months`, `1 year` |
| Quantas vezes — Para sempre | `metadata.billing_repeat_mode` = `forever` | Sim* | `forever` | Gera 1º ciclo; demais via job |
| Quantas vezes — Até a data | `billing_repeat_mode` = `until_date` + `metadata.billing_repeat_until` | — | — | Gera ciclos até a data |
| Quantas vezes — Algumas vezes | `billing_repeat_mode` = `count` + `metadata.billing_repeat_count` | — | — | N ciclos |
| Forma de pagamento | `metadata.payment_method_id` + `metadata.payment_method` (nome) | Sim* | 1ª ativa | FK `payment_methods` |
| Enviar por e-mail — Não | `metadata.billing_email_mode` = `none` | Não | `none` | |
| Enviar lembrete + boleto | `billing_email_mode` = `reminder_and_boleto` | — | — | |
| Enviar só lembrete | `billing_email_mode` = `reminder_only` | — | — | Usa `metadata.billing_email` ou e-mail do cliente |
| Centro de custo | `metadata.cost_center_id` | Não | — | FK `cost_centers` |
| Plano de contas | `metadata.chart_of_account_id` | Não | — | FK `chart_of_accounts` |
| Desejo gerar a próxima fatura agora | `generate_first_invoice` (request) | Não | `true` | Dispara `BillingCycleGeneratorService` + `BillingService` |

Ciclos persistidos em `billing_cycles` (RN-FAT-28 / RN-REC-01). Valor do ciclo = `commercial_documents.total`.

## Produtos

| GestãoClick | Campo Gestão Hub | Obrigatório | Regras |
|---|---|:---:|---|
| Produto (linha) | `items[].product_id` | Sim (≥1) | Autocomplete produto |
| Detalhes | `items[].description` | Não | Texto livre |
| Quantidade | `items[].quantity` | Sim | > 0 |
| Valor unitário | `items[].unit_price` | Sim | ≥ 0 |
| Subtotal linha | `items[].total` | Calc | `qty × unit_price` |
| Adicionar produto | — | — | Linha dinâmica |

Alocação S/N não é exigida na criação rápida (`metadata.allocation_mode` = `generic`).

## Entrega / Retirada

| GestãoClick | Campo Gestão Hub | Obrigatório | Regras |
|---|---|:---:|---|
| Data entrega | `metadata.delivery_scheduled_date` | Não | Opcional na criação |
| Hora entrega | `metadata.delivery_scheduled_time` | Não | HH:MM |
| Endereço entrega | `metadata.delivery_address_detail` (objeto) + `delivery_address` (texto) | Não | CEP, logradouro, nº, complemento, bairro, cidade, UF |
| Data retirada | `metadata.pickup_scheduled_date` | Não | |
| Hora retirada | `metadata.pickup_scheduled_time` | Não | |
| Endereço retirada | `metadata.pickup_address_detail` + `return_location` | Não | Mesma estrutura |

Endereços do parceiro não bloqueiam o fluxo (diferente do wizard de 22 etapas).

## Anexos, observações e totais

| GestãoClick | Campo Gestão Hub | Regras |
|---|---|---|
| Anexos | `HasAttachments` / pós-criação | Mesmo padrão dos demais documentos |
| Observações | `notes` | Texto livre |
| Total | `subtotal` (soma itens) | Calculado |
| Acréscimo | `metadata.surcharge_amount` | Soma ao total |
| Desconto | `discount` | Subtrai do total |
| Total do contrato | `total` | `subtotal + acréscimo − desconto` |

## Campos internos Gestão Hub (não expostos no GC)

| Campo | Default criação rápida | Motivo |
|---|---|---|
| `branch_id` | Filial principal | Sequência e fiscal |
| `warehouse_id` | 1º depósito da filial | Estoque futuro |
| `metadata.allocation_mode` | `generic` | S/N na separação |
| `metadata.create_separation` | `true` | Compromisso operacional |
| `metadata.generate_contract` | `false` | Contrato sob demanda |
| `metadata.requires_approval` | `false` | Fluxo direto |

## Fluxo de criação (Gestão Hub)

```mermaid
flowchart TD
    A[Formulário único RentalQuickForm] --> B[POST commercial.rentals.store]
    B --> C[RentalService.create]
    C --> D[commercial_documents + items + parties]
    D --> E{billing_next_due_date?}
    E -->|Sim| F[BillingCycleGeneratorService]
    E -->|Não| H[Fim]
    F --> G{generate_first_invoice?}
    G -->|Sim| I[BillingService → título + fatura]
    G -->|Não| H
    I --> H
```

## Paridade UX

| Aspecto | GestãoClick | Gestão Hub (RentalQuickForm) |
|---|---|---|
| Etapas | 1 página | 1 página (seções colapsáveis) |
| Faturamento na criação | Sim | Sim |
| Gerar 1ª fatura | Checkbox | Checkbox (default marcado) |
| Wizard avançado | — | Mantido em código (`RentalWizardForm`) para evolução |
