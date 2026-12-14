<?php

return [

    /*
    | Conexão do log de uso: cópia da central com conexão separada, fora das transações de quem chamou a IA.
    | Nos testes aponta para a própria central, para ser desfeita junto com o teste.
    */
    'connection' => env('AI_USAGE_CONNECTION', 'ai_usage'),

    /*
    | Dias que os textos de entrada e saída das chamadas de IA ficam guardados. Tokens e custos nunca expiram.
    */
    'payload_retention_days' => (int) env('AI_USAGE_PAYLOAD_RETENTION_DAYS', 180),

    /*
    | Cotação USD→BRL usada só quando nenhuma PTAX foi sincronizada ainda (o registro fica marcado).
    */
    'fallback_usd_brl' => env('AI_USAGE_FALLBACK_USD_BRL', '5.50'),

    /*
    | Endpoint público do Banco Central (Olinda) com a PTAX diária do dólar.
    */
    'ptax_url' => env('AI_USAGE_PTAX_URL', 'https://olinda.bcb.gov.br/olinda/servico/PTAX/versao/v1/odata'),

    /*
    | Limite de caracteres por campo de texto guardado (proteção contra payloads gigantes).
    */
    'max_payload_chars' => (int) env('AI_USAGE_MAX_PAYLOAD_CHARS', 2_000_000),

    /*
    | Padrões mascarados antes de gravar os textos (chaves de API, tokens, senhas).
    */
    'redact_patterns' => [
        '/sk-[A-Za-z0-9_\-]{16,}/',
        '/sk-ant-[A-Za-z0-9_\-]{16,}/',
        '/Bearer\s+[A-Za-z0-9\._\-]{16,}/i',
        '/("?(?:password|senha|secret|api_key|token)"?\s*[:=]\s*)"[^"]{4,}"/i',
    ],

    /*
    | Intervalo mínimo (segundos) entre avisos em tempo real de novo consumo para o Cockpit da empresa.
    */
    'broadcast_throttle_seconds' => (int) env('AI_USAGE_BROADCAST_THROTTLE', 10),
];
