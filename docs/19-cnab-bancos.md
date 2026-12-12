# CNAB multibanco — bancos e capacidades

Documentação de referência para cobrança CNAB (boletos, remessa e retorno) no Gestão Hub.

## Arquitetura

- **Domínio:** `app/Cnab/` — adapters por banco em `app/Cnab/Banks/{Slug}/Adapter.php`
- **Factory:** `CnabBankAdapterFactory` descobre adapters automaticamente (sem `match` central)
- **Registry:** `BankCapabilityRegistry` expõe capacidades por código COMPE
- **Services:** `app/Services/Cnab/` — geração, remessa, retorno, estorno
- **Persistência:** `bank_slips`, `cnab_files`, `cnab_file_items`, `cnab_occurrences`

## Biblioteca base

Pacote `eduardokum/laravel-boleto` encapsulado atrás de `App\Cnab\*`. Bancos com implementação CNAB 400 via lib:

| Código | Banco | Remessa | Retorno | Boleto |
|--------|-------|---------|---------|--------|
| 001 | Banco do Brasil | Sim | Sim | Sim |
| 237 | Bradesco | Sim | Sim | Sim |
| 341 | Itaú | Sim | Sim | Sim |
| 033 | Santander | Sim | Sim | Sim |
| 104 | Caixa | Sim | Sim | Sim |
| 399 | HSBC | Sim | Sim | Sim |

Demais bancos registrados em `app/Cnab/Banks/` com `pending_layout: true` até layout custom ser implementado.

## Configuração de conta

Em **Configurações → Contas financeiras**, habilite **Cobrança CNAB** e preencha campos exigidos pelo banco (carteira, convênio, etc.). Campos dinâmicos vêm de `BankCapability::requiredAccountFields`.

## Fluxos

### Impressão de boleto

1. Título a receber com forma de pagamento que gera boleto + conta CNAB habilitada
2. `BankSlipGenerationService::ensureCurrentSlip()` na impressão
3. `BoletoAssembler` usa `our_number` e `digitable_line` reais

### Remessa (movimento 01 / 02)

- **01** — Entrada/registro de título (`draft` → `remitted`)
- **02** — Pedido de baixa (`write_off_pending` ou elegíveis)

Hub: **Financeiro → Boletos → Gerar remessa**

### Retorno

Upload `.RET` no hub; `CnabReturnService` + `CnabOccurrenceProcessor` registram ocorrências e liquidam títulos via `SettlementService`.

### Estorno de faturamento

`BillingReversalService`:

- Cancela o título (auditoria) e devolve o ciclo a `pending` (RN-FAT-46) — estorno ≠ cancelamento do ciclo
- Boleto **sem remessa** (`draft`) → cancela slip localmente
- Boleto **remitted/registered** → `write_off_pending` + ocorrência `write_off_requested` (remessa 02)

## Permissões

| Permissão | Uso |
|-----------|-----|
| `financial.boletos.view` | Hub, impressão |
| `financial.boletos.remit` | Gerar remessa |
| `financial.boletos.return` | Processar retorno |

## Canais de tela

- Hub: `financial/boletos`
- CR: aba **CNAB** no painel do título
- Faturamento: estornar + imprimir boleto no ciclo faturado
- Configuração: campos CNAB na conta bancária

## Adicionar banco

1. Criar `app/Cnab/Banks/{Slug}/Adapter.php` estendendo `AbstractBankAdapter`
2. Implementar `capability()`, e conforme suporte: `buildSlip`, `generateRemittance`, `parseReturn`
3. Rodar testes em `tests/Feature/Financial/CnabBankSlipTest.php`
4. Documentar ficha em `docs/cnab/banks/{slug}.md`

## Referências

- [FEBRABAN CNAB](https://www.febraban.org.br/)
- [eduardokum/laravel-boleto](https://github.com/eduardokum/laravel-boleto)
- Plano interno: CNAB multibanco (boleto, remessa, retorno)
