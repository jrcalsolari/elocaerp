<?php

/*
|--------------------------------------------------------------------------
| Importação de cadastros (planilha / JSON)
|--------------------------------------------------------------------------
|
| O arquivo vai do navegador direto ao bucket temporário (URL pré-assinada) e é processado
| na fila: o Lambda HTTP nunca recebe o corpo do arquivo. A importação é atômica (uma única
| transação), então precisa caber numa execução do worker (timeout de 960 s em produção).
|
*/

return [
    'max_bytes' => (int) env('IMPORT_MAX_BYTES', 50 * 1024 * 1024),

    /** JSON é decodificado inteiro em memória: limite próprio, menor. */
    'max_json_bytes' => (int) env('IMPORT_MAX_JSON_BYTES', 20 * 1024 * 1024),

    'max_rows' => (int) env('IMPORT_MAX_ROWS', 50000),

    /** Abaixo do timeout do worker SQS (960 s) para sobrar margem ao rollback. */
    'job_timeout' => (int) env('IMPORT_JOB_TIMEOUT', 900),

    /** A cada N linhas o progresso é gravado e transmitido em tempo real. */
    'progress_every' => (int) env('IMPORT_PROGRESS_EVERY', 200),

    /** Erros guardados no run (o relatório completo é gerado sob demanda). */
    'max_stored_errors' => (int) env('IMPORT_MAX_STORED_ERRORS', 1000),

    /** Erros devolvidos à tela de revisão. */
    'max_preview_errors' => 200,

    /** Com tantos erros a simulação para: o arquivo claramente não está mapeado certo. */
    'abort_after_errors' => (int) env('IMPORT_ABORT_AFTER_ERRORS', 5000),

    'sample_rows' => 5,

    /** Valores não encontrados listados por coluna de relacionamento na revisão. */
    'unresolved_sample' => 12,

    /** Runs não concluídos são descartados (e o arquivo temporário apagado) depois disso. */
    'prune_after_hours' => (int) env('IMPORT_PRUNE_AFTER_HOURS', 24),
];
