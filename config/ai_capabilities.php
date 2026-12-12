<?php

/*
|--------------------------------------------------------------------------
| Ferramentas inteligentes do copiloto (barra de capacidades)
|--------------------------------------------------------------------------
|
| Limiares das verificações determinísticas (probes) e limites de execução.
| Valores de referência — ajuste por ambiente via .env quando necessário.
|
*/

return [
    'featured_limit' => (int) env('AI_CAPABILITIES_FEATURED', 4),

    'max_steps' => (int) env('AI_CAPABILITIES_MAX_STEPS', 8),

    'probe_cache_seconds' => (int) env('AI_CAPABILITIES_PROBE_CACHE', 60),

    'stale_quotation_days' => 15,

    'rental_ending_days' => 15,

    'inactive_customer_days' => 90,

    'idle_asset_days' => 60,

    'duplicate_payable_window_days' => 3,

    'max_discount_percent' => (float) env('AI_CAPABILITIES_MAX_DISCOUNT', 10),

    'late_interest_monthly_percent' => 1.0,

    'late_fine_percent' => 2.0,

    'purchase_recent_days' => 90,

    'purchase_history_months' => 12,

    'purchase_price_increase_percent' => 15,

    'stuck_fiscal_document_hours' => 24,

    'long_open_maintenance_days' => 15,

    // Janela (dias) da auditoria de visitas concluídas sem formulário, assinatura ou foto.
    'completed_visit_report_days' => 30,

    'history_max_events' => 200,
];
