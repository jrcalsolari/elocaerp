# Banco do Brasil (001)

- **Adapter:** `App\Cnab\Banks\Bb\Adapter`
- **Layout:** CNAB 400 via `eduardokum/laravel-boleto`
- **Campos obrigatórios:** `convenio`, `wallet`, `wallet_variation`

## Remessa

Movimentos 01 (entrada) e 02 (baixa) suportados.

## Retorno

Ocorrências mapeadas em `OccurrenceMap` do adapter.
