<?php

declare(strict_types=1);

return [

    /*
    |--------------------------------------------------------------------------
    | Staging: adiar gravação no ERP até Confirmação
    |--------------------------------------------------------------------------
    */
    'defer_erp_commit' => (bool) env('ACTIVATION_DEFER_ERP_COMMIT', true),

    /*
    |--------------------------------------------------------------------------
    | Aceite / aprovação em massa de propostas (fila + chunks Lambda)
    |--------------------------------------------------------------------------
    */
    'bulk_approve' => [
        'async_threshold' => (int) env('ACTIVATION_BULK_APPROVE_ASYNC_THRESHOLD', 40),
        'chunk_size' => (int) env('ACTIVATION_BULK_APPROVE_CHUNK_SIZE', 100),
        'job_timeout_seconds' => (int) env('ACTIVATION_BULK_APPROVE_JOB_TIMEOUT', 180),
    ],

    /*
    |--------------------------------------------------------------------------
    | Confirmação de importação no ERP (fila + chunks Lambda)
    |--------------------------------------------------------------------------
    */
    'import_commit' => [
        'chunk_size' => (int) env('ACTIVATION_IMPORT_COMMIT_CHUNK_SIZE', 50),
        'job_timeout_seconds' => (int) env('ACTIVATION_IMPORT_COMMIT_JOB_TIMEOUT', 300),
        'stale_grace_seconds' => (int) env('ACTIVATION_IMPORT_COMMIT_STALE_GRACE', 120),
    ],

    /*
    |--------------------------------------------------------------------------
    | Parsers por tipo de XML (NF-e/NFC-e sempre ativos)
    |--------------------------------------------------------------------------
    */
    'parsers' => [
        'nfse' => true,
        'cte' => true,
        'mdfe' => true,
    ],

];
