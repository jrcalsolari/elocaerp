# Paridade Auvo Mobile × Gestão Hub

Auditoria **funcional** Auvo Mobile 2.6.1 (REA) vs Gestão Hub. Paridade Field Control ([23](23-paridade-fieldcontrol-implementacao.md)) **não substitui** esta matriz.

**Fonte Auvo:** `AUVO_Mobile___Documenta__o_T_cnica_e_Funcional.md` (139 telas, 176 REST).  
**ICP:** locação + field — Auvo OPS/Jonas fora do roadmap padrão ([10](10-premissas-e-decisoes-pendentes.md)).

## Legenda

| Status | Significado |
|--------|-------------|
| OK | Fluxo completo equivalente |
| Parcial | API ou UX incompleta |
| Gap | Ausente |
| N/A | Fora ICP / ERP web substitui |

## Cruzamento H1 × AUVO-M

| Backlog | AUVO-M | Status pós-H1 | Evidência GH |
|---------|--------|---------------|--------------|
| FLDAUVO-H1-05 | AUVO-M11 | Parcial→OK | [`FieldMobileBackpackConsumeService`](app/Services/Field/FieldMobileBackpackConsumeService.php), sync `storage_consume`, [`ServiceOrderScreen`](apps/field-technician/src/screens/ServiceOrderScreen.tsx) |
| FLDAUVO-H1-04 | AUVO-M12 | Parcial | [`FieldVisitPostCompletionService`](app/Services/Field/FieldVisitPostCompletionService.php), e-mail pós-conclusão |
| FLDAUVO-H1-01 | AUVO-M37 | Parcial→OK | [`FieldVisitRatingService`](app/Services/Field/FieldVisitRatingService.php), `field.satisfaction.*`, disparo em pós-conclusão |
| FLDAUVO-H1-02 | AUVO-M06 | Parcial→OK | [`FieldVisitTraveledKmService`](app/Services/Field/FieldVisitTraveledKmService.php), relatório `campo.km_rodado` |
| FLDAUVO-H1-03 | AUVO-M14–15 | Parcial | [`FieldMobileQuotationService`](app/Services/Field/FieldMobileQuotationService.php), [`FieldMobileQuotationMailService`](app/Services/Field/FieldMobileQuotationMailService.php), UI [`QuotationsScreen`](apps/field-technician/src/screens/QuotationsScreen.tsx) |

## Decisão produto — fatura mobile (AUVO-M17–19)

**Decisão (2026-10-25):** fatura e recebimento permanecem no **ERP web** (`financial_titles`, `fiscal_documents`). **N/A** no app técnico para ICP locação+field; prestador B2B puro pode usar web + NF. Ver [10 — Decisão fatura mobile Auvo](10-premissas-e-decisoes-pendentes.md#decisão-fatura-mobile-auvo).

## Matriz AUVO-M001–M042

| ID | Capacidade | Status | Pri | Evidência GH |
|----|------------|--------|-----|--------------|
| AUVO-M01 | Agenda + sync | OK | — | `ActivitiesListScreen`, `field/sync/pull` |
| AUVO-M02 | Nova tarefa app | Parcial | P1 | `POST field/mobile/dispatch/visits`, policy `allow_create_service_order` |
| AUVO-M03 | Pausa/retomar + motivo | Parcial | P1 | `paused` + [`FieldMobilePauseReasonApiController`](app/Http/Controllers/Api/V1/Field/FieldMobilePauseReasonApiController.php) |
| AUVO-M04 | Reagendar | Parcial | P1 | `PATCH field/visits/{id}/dispatch`, manager `updateDispatch` |
| AUVO-M05 | Tags tarefa | Gap | P2 | — |
| AUVO-M06 | Km rodado | OK | P0 | H1-02 services + report |
| AUVO-M07 | Geofence check-in auto | Parcial | P1 | [`FieldGeofenceAutoService`](app/Services/Field/FieldGeofenceAutoService.php) |
| AUVO-M08 | Check-in sem GPS | Parcial | P2 | transição manual visita |
| AUVO-M09 | Filtros pendência/execução | Parcial | P2 | `PendingTasksScreen` |
| AUVO-M10 | Palavra-chave / tipo | Parcial | P2 | `mobile/lookups/activity-types` |
| AUVO-M11 | Prod/serv/materiais OS | OK | P1 | order-lines + storage consume |
| AUVO-M12 | Assinar + enviar relatório | Parcial | P0 | sign + pós-conclusão e-mail |
| AUVO-M13 | Equipamento na tarefa | OK | — | equipments API + OS hub |
| AUVO-M14 | Orçamento CRUD campo | Parcial | P0 | quotations API + UI create |
| AUVO-M15 | Orçamento e-mail | Parcial | P0 | `POST mobile/quotations/{id}/send` |
| AUVO-M16 | Histórico alterações orç. | Gap | P2 | activity log parcial ERP |
| AUVO-M17–19 | Fatura mobile | N/A | — | decisão ERP web |
| AUVO-M20 | Novo cliente | Parcial | P1 | `CustomerCreateScreen` |
| AUVO-M21 | CNPJ Receita | Parcial | P1 | `api/v1/brazilian/cnpj` + mobile lookup |
| AUVO-M22–23 | CRM mobile rico | Gap | P2 | partners web |
| AUVO-M24–25 | CRUD equip/prod app | Parcial/Gap | P2 | install + catálogo |
| AUVO-M26 | Despesas tipos | Parcial | P2 | `field_expenses` |
| AUVO-M27–28 | Formulário 11 tipos | Parcial | P1 | [`FieldFormRenderer`](apps/field-shared/components/FieldFormRenderer.tsx) estendido |
| AUVO-M29–31 | Editor foto / voz | Gap | P2 | watermark only |
| AUVO-M32 | Mapa | OK/Parcial | — | `MapTabScreen`, `DayNavigationScreen` |
| AUVO-M33 | Ajuda GPS | Gap | P2 | — |
| AUVO-M34 | Ponto base | OK | P1 | `PATCH field/mobile/me/base-point` |
| AUVO-M35–36 | Gestor equipe | Parcial | P1 | [`FieldMobileManagerSummaryApiController`](app/Http/Controllers/Api/V1/Field/FieldMobileManagerSummaryApiController.php) |
| AUVO-M37 | Satisfação | OK | P0 | rating + config tenant |
| AUVO-M38 | Offline profundo | Parcial | P1 | AsyncStorage sync v2 |
| AUVO-M39 | Multipart upload | Parcial | P2 | 50MB single upload |
| AUVO-M40–42 | SSO/SOAP/MQTT/indique | N/A | — | — |

## Checklist E2E (Auvo-like)

| # | Fluxo | Automatizado | Manual browser/app |
|---|--------|--------------|-------------------|
| E1 | Pull offline → visitas cache | `FieldSyncV2Test` | OK (2026-10-25) |
| E2 | Visita → form → foto → assinatura | `FieldMobileApiTest` parcial | Parcial — smoke Expo recomendado |
| E3 | Consumo mochila na OS | `FieldFuncParityTest` | OK (2026-10-25) |
| E4 | Orçamento create + send e-mail | `FieldAuvoH1Test` | OK (2026-10-25) |
| E5 | Conclusão → km + e-mail satisfação | `FieldAuvoH1Test` (km + settings) | Parcial — fluxo completo visita no browser |
| E6 | Gestor resumo equipe | `FieldAuvoH1Test` | OK (2026-10-25) |
| E7 | Relatório km web | `FieldAuvoH1Test` (`campo.km_rodado`) | OK (2026-10-25) |

**Nota:** testes Feature cobrem happy path H1; validação visual nos apps Expo permanece recomendada antes de release.

## Manutenção

Revisar quando: nova versão Auvo Mobile REA; fechamento item H2/H3; alteração API `field.*`.
