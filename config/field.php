<?php

return [
    /*
    | Valor unitário mensal por licença Field Service (billing master).
    | Use 0 para apenas registrar métricas sem valor financeiro.
    */
    'license_unit_price' => (float) env('FIELD_LICENSE_UNIT_PRICE', 0),

    /*
    | Intervalo sugerido (segundos) para envio de GPS no app colaborador.
    */
    'mobile_gps_interval_seconds' => (int) env('FIELD_MOBILE_GPS_INTERVAL', 60),

    /*
    | Base URL OSRM para rotas do app colaborador (dev: serviço público ou container local).
    */
    'osrm_base_url' => env('FIELD_OSRM_BASE_URL', 'https://router.project-osrm.org'),

    /*
    | URL VROOM (VRP multi-veículo). Vazio = usa TSP OSRM apenas.
    */
    'vroom_url' => env('FIELD_VROOM_URL', ''),

    /*
    | Gera conta a receber no tenant ao emitir faturamento (field:issue-license-billing --with-financial-titles).
    */
    'license_billing_auto_financial_title' => filter_var(
        env('FIELD_LICENSE_AUTO_FINANCIAL_TITLE', false),
        FILTER_VALIDATE_BOOL,
    ),

    /*
    | Vencimento do título: fim do mês de referência + N dias.
    */
    'license_billing_due_days' => (int) env('FIELD_LICENSE_BILLING_DUE_DAYS', 10),

    /*
    | Após gerar título, cria rascunho NFS-e no tenant (field:issue-license-billing --with-nfse).
    */
    'license_billing_auto_nfse' => filter_var(
        env('FIELD_LICENSE_AUTO_NFSE', false),
        FILTER_VALIDATE_BOOL,
    ),

    /*
    | Transmite NFS-e após rascunho (--emit-nfse / --full).
    */
    'license_billing_auto_emit_nfse' => filter_var(
        env('FIELD_LICENSE_AUTO_EMIT_NFSE', false),
        FILTER_VALIDATE_BOOL,
    ),

    /*
    | Emissão síncrona (FISCAL_SYNC_TRANSMISSION) no pipeline de licenças.
    */
    'license_billing_nfse_sync' => filter_var(
        env('FIELD_LICENSE_NFSE_SYNC', true),
        FILTER_VALIDATE_BOOL,
    ),
];
