<?php

use App\Models\CommercialDocument;
use App\Services\Commercial\CommercialDocumentShowResolver;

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
    | Ações de tela executadas pelos copilotos. O catálogo é descoberto das rotas da própria tela
    | (rotas não-GET do mesmo prefixo + FormRequest + permissão): aqui ficam só exclusões e ajustes.
    | Padrões aceitam curinga (*) e valem sobre o nome da rota.
    */
    'screen_actions' => [
        // Rotas que o copiloto nunca dispara (lote, exportação, painéis internos). Ações cujo FormRequest
        // pede arquivo (file/image/mimes) já ficam de fora automaticamente.
        'exclude' => [
            'api.*',
            '*.export',
            '*.bulk-*',
            '*.import-xml',
            '*.attachments.*',
            '*.panel',
        ],
        // Ações com efeito externo ou difícil de desfazer: o cartão de confirmação mostra aviso reforçado.
        'irreversible' => [
            '*.emit',
            '*.emit-*',
            '*.bill',
            '*.cancel',
            '*.destroy',
            '*.inutilize',
            '*.reverse',
            '*.generate',
            '*.remittances.store',
            '*.process-recurring',
        ],
        // Ações com efeito fora do banco (SEFAZ, banco, e-mail ao cliente): não são ensaiadas antes do cartão.
        // As demais rodam num ensaio (transação desfeita) para o cartão só aparecer quando a tela aceitar a ação.
        'no_dry_run' => [
            '*.emit',
            '*.emit-*',
            '*.bill',
            '*.consult',
            '*.inutilize',
            '*.correction',
            '*.generate',
            '*.remittances.store',
            '*.process-recurring',
            'fiscal.documents.cancel',
        ],
        // Prefixos de rotas compartilhadas entre telas (só entram quando vinculam o mesmo model da tela).
        'shared_prefixes' => [
            'commercial.documents.',
        ],
        // Estado do registro que a tela mostra antes de agir (ex.: transições disponíveis): model => [classe, método].
        'record_state' => [
            CommercialDocument::class => [CommercialDocumentShowResolver::class, 'resolve'],
        ],
        // Valores que o ensaio lê do registro resultante para o cartão (calculados pelo Service, ex.: preço da tabela).
        'result_money_attributes' => [
            'subtotal' => 'Subtotal',
            'discount' => 'Desconto',
            'total' => 'Total',
            'amount' => 'Valor',
        ],
        // Campo do payload que recebe a nova situação nas ações de transição.
        'transition_field' => 'status',
        // Grupos de middleware que não se aplicam à chamada interna (sessão, CSRF, Inertia).
        'skip_middleware' => ['web'],
        'lookup_limit' => (int) env('AI_SCREEN_ACTION_LOOKUP_LIMIT', 8),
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
