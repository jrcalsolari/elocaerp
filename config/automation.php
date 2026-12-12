<?php

return [
    /*
    | Executores PHP por catalog_key (varreduras hardcoded). Desligado por padrão:
    | cargos devem usar WorkflowAutomationAgent + ferramentas.
    */
    'use_legacy_catalog_executors' => filter_var(env('AUTOMATION_LEGACY_CATALOG_EXECUTORS', false), FILTER_VALIDATE_BOOL),

    /** Usuário que assina permissões das tools (default: primeiro is_master). */
    'acting_user_id' => env('AUTOMATION_ACTING_USER_ID'),

    'max_subflow_depth' => (int) env('AUTOMATION_MAX_SUBFLOW_DEPTH', 10),

    /** Disparo manual (Executar agora) roda na mesma requisição para feedback imediato no diário. */
    'sync_manual_runs' => filter_var(env('AUTOMATION_SYNC_MANUAL_RUNS', true), FILTER_VALIDATE_BOOL),

    /** Webhooks de entrada (Central de agentes › Webhooks de entrada). */
    'inbound_webhooks' => [
        'max_payload_bytes' => (int) env('INBOUND_WEBHOOK_MAX_PAYLOAD_BYTES', 1_048_576),
        'rate_limit_per_minute' => (int) env('INBOUND_WEBHOOK_RATE_LIMIT', 120),
        'retention_days' => (int) env('INBOUND_WEBHOOK_RETENTION_DAYS', 30),
        'listen_minutes' => (int) env('INBOUND_WEBHOOK_LISTEN_MINUTES', 10),
        'secret_grace_hours' => (int) env('INBOUND_WEBHOOK_SECRET_GRACE_HOURS', 24),
        'queue' => env('INBOUND_WEBHOOK_QUEUE'),
    ],
];
