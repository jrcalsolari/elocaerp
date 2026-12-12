<?php

return [
    'fiscal_rejection_enabled' => filter_var(env('AI_ASSISTANT_FISCAL_REJECTION_ENABLED', true), FILTER_VALIDATE_BOOL),

    'provider' => env('AI_ASSISTANT_PROVIDER', env('CONSTRUTOR_AI_PROVIDER', 'openai')),
    'model' => env('AI_ASSISTANT_MODEL', env('CONSTRUTOR_AI_MODEL', 'gpt-4o-mini')),
    'timeout' => (int) env('AI_ASSISTANT_TIMEOUT', 120),

    // Mostra a resposta do copiloto enquanto ela é escrita (trechos via Soketi no canal da conversa).
    'streaming' => (bool) env('AI_ASSISTANT_STREAMING', true),
    'max_history_messages' => (int) env('AI_ASSISTANT_MAX_HISTORY', 30),

    /*
    | Modelo por papel do agente. orchestrator = GIA (AI_COCKPIT_MODEL tem precedência), screen = copilotos
    | de tela e subagentes delegados, automation = fluxos automáticos, utility = resumo/compactação.
    */
    'models' => [
        'orchestrator' => env('AI_ORCHESTRATOR_MODEL'),
        'screen' => env('AI_SCREEN_MODEL'),
        'automation' => env('AI_AUTOMATION_MODEL'),
        'utility' => env('AI_UTILITY_MODEL'),
    ],

    'limits' => [
        'max_tokens_per_month' => (int) env('AI_MAX_TOKENS_PER_MONTH', 0),
        'requests_per_minute' => (int) env('AI_REQUESTS_PER_MINUTE', 20),
    ],

    /*
    | Teto de passos (tool calls) por turno, por papel do agente.
    */
    'max_steps' => [
        'orchestrator' => (int) env('AI_MAX_STEPS_ORCHESTRATOR', 14),
        'screen' => (int) env('AI_MAX_STEPS_SCREEN', 10),
        'automation' => (int) env('AI_MAX_STEPS_AUTOMATION', 12),
    ],

    'cockpit' => [
        'agent_name' => env('AI_COCKPIT_AGENT_NAME', 'Gia'),
        'provider' => env('AI_COCKPIT_PROVIDER'),
        'model' => env('AI_COCKPIT_MODEL'),
        'tts_provider' => env('AI_COCKPIT_TTS_PROVIDER', 'eleven'),
        'tts_model' => env('AI_COCKPIT_TTS_MODEL', 'eleven_flash_v2_5'),
        'tts_language' => env('AI_COCKPIT_TTS_LANGUAGE'),
        'tts_voice_settings' => [
            'stability' => (float) env('AI_COCKPIT_TTS_STABILITY', 0.42),
            'similarity_boost' => (float) env('AI_COCKPIT_TTS_SIMILARITY', 0.82),
            'style' => (float) env('AI_COCKPIT_TTS_STYLE', 0.12),
            'use_speaker_boost' => filter_var(env('AI_COCKPIT_TTS_SPEAKER_BOOST', true), FILTER_VALIDATE_BOOL),
        ],
        'voice_id' => env('AI_COCKPIT_VOICE_ID'),
        'compact_chars' => (int) env('AI_COCKPIT_COMPACT_CHARS', 60000),
        'keep_recent_messages' => (int) env('AI_COCKPIT_KEEP_RECENT_MESSAGES', 8),
        'log_turns' => (bool) env('AI_COCKPIT_LOG_TURNS', false),
    ],

    /*
    | Arquivos gerados pela GIA (ExportErpDataTool): vão para o bucket temporário com URL pré-assinada.
    */
    'exports' => [
        'max_rows' => (int) env('AI_EXPORT_MAX_ROWS', 5000),
    ],

    /*
    | Base de conhecimento da GIA (SearchErpKnowledgeTool): menu real do ERP + documentos funcionais.
    | Só documentos voltados ao uso do produto; guias internos e benchmarks ficam de fora.
    */
    'knowledge' => [
        'menu_file' => 'resources/js/config/routeTabs.js',
        'partner_roles_file' => 'resources/js/config/partnerRoles.js',
        'docs' => [
            'docs/01-visao-do-produto.md',
            'docs/02-glossario-do-dominio.md',
            'docs/03-requisitos-funcionais.md',
            'docs/04-regras-de-negocio.md',
            'docs/05-estados-e-transicoes.md',
            'docs/06-fluxos-de-usuario.md',
            'docs/07-mapa-de-telas.md',
            'docs/09-cenarios-de-aceite.md',
            'docs/15-matriz-fiscal-brasileira.md',
            'docs/18-field-service.md',
            'docs/19-ativador-fiscal.md',
            'docs/19-cnab-bancos.md',
            'docs/25-field-routing.md',
        ],
    ],
];
