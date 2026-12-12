# Implanter Agent — rodada júnior (2026-11-16, reimport 7 — **histórico**)

Projeto: **Implantação 202603** — `01a1e2c6-7bd3-7205-ad90-4eed958b265b` (762 XML).

**Estado atual:** fluxo júnior validado até **5. Histórico** (`fiscal: completed`, 744 comerciais `ready`, 2 grupos + 38 vínculos tributários).

## Ciclo executado

```bash
./vendor/bin/sail artisan queue:work   # terminal 1
./vendor/bin/sail artisan activation:restart-batch storage/app/activation-ingest/202603 \
  --tenant=demo --purge-cadastros --wait-queue
```

| Fase | Resultado |
|------|-----------|
| Coleta | 745 efetivados, 7 erro, 1 ignorado, 9 validados (cauda) |
| Cadastros | 362 parceiros + 45 produtos propostos |
| Diagnóstico | `awaiting_cadastros` → após cadastros `completed` |
| Tributação | 2 `tax_group_create` + 38 `product_tax_group` (match ou grupo novo) |
| Histórico | 745 comerciais **ready** → jornada **5. Histórico comercial** |

## Correções desta rodada (robustez júnior)

| ID | Problema | Correção |
|----|----------|----------|
| AT-10 | Após tributação, júnior ia para Prontidão/Coleta; comerciais ficavam `draft` | `promoteImportWaveDraftsToReady` no gate (análise, waive, aprovação tributária) |
| AT-11 | 9 notas `validated` prendiam etapa em Coleta | Jornada: cauda ≤2% com ≥97% efetivados; não bloqueia se tributação OK |
| AT-12 | Júnior não sabia reexecutar análise após cadastros | Hints na jornada (cadastros → diagnóstico → tributação → histórico) |

## Sequência na UI (validada)

1. Coleta → 2. Cadastros (`Aprovar parceiros` + fila) → 3. Diagnóstico (reanalisar) → 4. Tributação (grupos antes de vínculos) → 5. Histórico (`Aprovar comerciais`, 745) → 6. Prontidão.

**URL:** http://demo.localhost/platform/activation?project=01a1e2a5-f347-735e-8006-9ad06f0322a9

## Pendente operacional

- [ ] Bulk 745 comerciais (assíncrono; `queue:work`)
- [ ] 7 erros + 9 validados na aba Coleta
- [ ] Prontidão (locação manual, conciliações)