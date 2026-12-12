# Implanter Agent — análise fiscal (RF/RN)

## Escopo

- **Leitura incremental:** a cada XML normalizado, `ActivationXmlIntrinsicAuditService` valida coerência do documento (NCM, CFOP×tpNF, totais, datas) e guarda achados no arquivo — **sem** exigir produto no cadastro.
- **Diagnóstico (lote):** lê os XML sem esperar aprovação de cadastro. Seis especialistas dão veredito separado: NCM vigente, CST/CSOSN, alíquotas de PIS/COFINS, IBS/CBS, consistência do lote e coerência da nota. Cada um usa a tabela oficial do próprio assunto e não copia o XML quando a tabela contradiz a nota. Um revisor do mesmo assunto relê a evidência; se não confirma, o parecer fica divergente e o sucessor de NCM não entra na proposta. O parecer fica em `fiscal_analysis_report.specialist_reviews`.
- **Simulação tributária (lote):** quando produto e filial já existem no ERP, compara tributos do XML com o `TaxEngineService`. Sem cadastro gravado, isso não bloqueia o diagnóstico nem a liberação das propostas.
- Agente `activation.fiscal` **somente propõe** `activation_proposals`; não altera cadastro nem aprova propostas.
- Aprovação tributária reutiliza `TaxGroupRulesService` e `TaxGroupPayloadValidator`.

## Jornada (6 etapas)

1. **Coleta** — upload e processamento; arquivos ficam em `staged` (sem gravar no ERP enquanto `ACTIVATION_DEFER_ERP_COMMIT=true`).
2. **Diagnóstico** — leitura fiscal do XML e correção das propostas; precede a confirmação do usuário.
3. **Propostas** — aceitar/rejeitar filiais, depósitos, parceiros, produtos, tributação, etc. (decisão `accepted`, sem ERP).
4. **Confirmação** — `import-commit` em lote (`ActivationImportCommitJob`): grava cadastros, fiscal e histórico.
5. **Histórico** — propostas aprovadas/rejeitadas e falhas de commit.
6. **Resultado** — checklist de prontidão (ex-Prontidão).

## Kinds de proposta

| Kind | Na aprovação |
|------|----------------|
| `tax_group_create` | Cria `TaxGroup` + `TaxGroupRulesService::sync` |
| `tax_group_rules` | Atualiza regras do grupo existente |
| `product_tax_group` | Atualiza `products.default_tax_group_id` |
| `fiscal_finding` | Informativo — **não** entra em “Aprovar tudo”; rejeitar ou “Ciência” |

## Estados

| Entidade | Campo | Valores |
|----------|-------|---------|
| Projeto | `fiscal_review_status` | `pending`, `scheduled`, `running`, `awaiting_cadastros`, `completed`, `failed`, `waived` |
| Proposta cadastro | `review_state` | `ready` na criação (parceiro/produto/natureza) |
| Proposta comercial/título | `review_state` | `draft` até onda de importação histórica |

## Reinício de lote (dev / implantação júnior)

Para repetir a rodada com corpus grande **sem** deixar parceiros “fantasma” no ERP de uma importação anterior:

```bash
# Reingestão + coleta + 1ª análise (comando único; processa a fila internamente)
./vendor/bin/sail artisan activation:restart-batch storage/app/activation-ingest/202603 \
  --tenant=demo --purge-cadastros --wait-queue --project="Implantação 202603"

# Na UI (bulk >40 propostas): mantenha queue:work em um terminal durante aprovações
./vendor/bin/sail artisan queue:work
```

- `--purge-cadastros` remove parceiros/produtos com `record_origin = activation_import`.
- `--wait-queue` drena a fila (`queue:work --stop-when-empty` em laço), espera a coleta e dispara a **1ª análise fiscal** (salvo `--skip-analysis`).

## Limites explícitos

- Não reemite NF, não altera XML importado, não executa operação comercial.
- Comparação tributária depende de filial, produto e (idealmente) natureza/grupo — pré-requisitos aparecem **agregados**, não um achado por linha.
- Grupo tributário sugerido a partir do XML cobre o cadastro inteiro do sistema: ICMS (padrão e `state_rules` por UF de destino), IPI, PIS, COFINS e IBS/CBS (CST + cClassTrib e alíquotas). Não reaproveita grupo só por CST/alíquota de ICMS.

## RN

- **RN-ATV-FIS-01:** Findings determinísticos referenciam `finding_id` e `activation_file_id`.
- **RN-ATV-FIS-02:** Bulk approve exclui `fiscal_finding`.
- **RN-ATV-FIS-03:** Aprovar ajustes fiscais exige `fiscal.tax_groups.create` ou `fiscal.tax_groups.update` conforme o kind.
- **RN-ATV-FIS-04:** Aprovar **documentos comerciais ou títulos** exige `fiscal_review_status` em `completed` ou `waived`, proposta `review_state = ready` e **zero** pendências `tax_group_create`, `tax_group_rules`, `product_tax_group`. Parceiros, produtos e naturezas **não** exigem revisão tributária prévia.
- **RN-ATV-FIS-05:** Ao concluir análise com `awaiting_cadastros` ou `completed`, ou ao dispensar revisão fiscal (`POST …/fiscal-review/waive`), propostas estruturais (`partner`, `product`, `operation_nature`) em `draft` passam a `ready`. Comerciais/títulos passam a `ready` somente quando `can_approve_import_wave` (revisão tributária concluída/dispensada **e** zero pendências `tax_group_*` / `product_tax_group`); isso ocorre ao final da análise, após aprovar o último ajuste tributário ou ao dispensar revisão. Dispensar exige `platform.activation.manage`.
- **RN-ATV-FIS-06:** A análise fiscal não começa no meio do envio. Os XML seguem em lotes; o diagnóstico só é disparado quando o usuário avança da Coleta, com o último lote já recebido e a fila de processamento vazia.
- **RN-ATV-FIS-07:** Progresso de processamento (fila, contagens por estado, análise fiscal) é enviado em `tenant.{tenantId}.activation.{projectId}` como `.activation.project.progress` (`ShouldBroadcastNow`); a tela recarrega props com debounce via Echo.
- **RN-ATV-FIS-08:** XML auxiliar (inutilização, cancelamento, CC-e, outros eventos, denegada) recebe `activation_files.state = skipped` (rótulo “Ignorado”), não conta como falha nem entra em “Reprocessar todas”.
- **RN-ATV-FIS-10:** Tipo reconhecido mas com parser desligado em `config/activation.php` (`parsers.* = false`) conta em KPI “reconhecido”, distinto de `error`; padrão é **NFS-e, CT-e e MDF-e ligados**.
- **RN-ATV-FIS-11:** Implantação histórica **não** gera `stock_movements` nem saldo.
- **RN-ATV-FIS-12:** Filial/depósito por CNPJ do XML; cadastro existente → proposta `accepted` automática; novos só no commit.
- **RN-ATV-FIS-09:** Achados de pré-requisito (`produto`, `filial`, `natureza`) são **agregados** e informativos. O diagnóstico conclui em `completed` com a leitura do XML e aplica correções nas propostas pendentes. `awaiting_cadastros` permanece só para lotes antigos até um reprocessamento.
- **RN-ATV-FIS-13:** Após `import_committed_at`, o projeto fica **somente leitura** na UI (sem upload, ignorar erro, aceitar/rejeitar, commit ou reprocessar diagnóstico); navegação entre etapas permanece liberada.
- **RN-ATV-FIS-14:** Arquivo em `error` pode ser ignorado (`skipped` + `classification.user_dismissed`); ignorados não entram na matriz tributária nem bloqueiam avanço Coleta → Diagnóstico.
- **RN-ATV-FIS-15:** Com fila vazia e notas em sucesso (`staged` com defer), `ScheduleActivationFiscalAnalysisJob` dispara `ActivationPostCollectionAnalysisJob` (NCM → matriz/divergências → `ActivationFiscalAnalysisService`).
- **RN-ATV-FIS-16:** Saída **Diagnóstico → Propostas** somente com `fiscal_review_status` conclusivo para revisão inicial: `completed`, `awaiting_cadastros` ou `waived`. Bloqueia `pending`, `scheduled`, `running` e `failed`.
- **RN-ATV-FIS-17:** Coleta filtra arquivos por `files_state` (`all`, `error`, `processing`, `success`, `skipped`) e permite **ignorar todos os erros** do projeto (`dismiss-errors`) com a mesma semântica do dismiss unitário.
- **RN-ATV-FIS-18:** O relatório `fiscal_analysis_report` persiste agregações de emissão (`emission_dashboard`), itens, logística, `strategic_insights` e `company_profile`; o copilot fiscal usa `GetActivationCompanyProfileTool` e deve contextualizar achados com o regime observado no XML (CRT).