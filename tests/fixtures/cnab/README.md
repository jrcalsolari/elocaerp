# Fixtures CNAB — retornos fictícios

Arquivos gerados por `sail artisan cnab:prepare-demo --fresh`.

## Bancos com remessa + retorno (lib 0.1)

| Código | Banco | RET registro (02) | RET liquidação (06) |
|--------|-------|-------------------|---------------------|
| 001 | Banco do Brasil | `RET_001_bb_registro.RET` | `RET_001_bb_liquidacao.RET` |
| 237 | Bradesco | `RET_237_bradesco_registro.RET` | `RET_237_bradesco_liquidacao.RET` |
| 341 | Itaú | `RET_341_itau_registro.RET` | `RET_341_itau_liquidacao.RET` |
| 104 | Caixa | `RET_104_caixa_registro.RET` | `RET_104_caixa_liquidacao.RET` |

## Bancos só retorno (remessa com limitação na lib)

| 033 | Santander | `RET_033_santander_*.RET` |
| 399 | HSBC | `RET_399_hsbc_*.RET` |

## Teste manual no browser

1. `sail artisan cnab:prepare-demo --fresh`
2. Acesse `http://demo.localhost/financial/boletos`
3. Baixe os `.RET` em `http://demo.localhost/demo/cnab/manifest.json` ou `/demo/cnab/returns/`
4. **Processar retorno**: selecione a conta do banco → upload do `.RET` de registro → depois liquidação
5. **Gerar remessa**: selecione boletos em rascunho da mesma conta → Gerar remessa
6. **Imprimir**: use Imprimir na listagem ou link `print_url` no manifest

O manifest completo fica em `public/demo/cnab/manifest.json` com `our_number`, `account_id` e URLs.
