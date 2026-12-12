<?php

return [
    'schema_version' => 2,

    /*
    | Agente do Construtor (estilo Lovable): loop com tools sobre os arquivos da tela.
    | explore_model é o subagente barato de investigação de dados.
    */
    'agent' => [
        'provider' => env('CONSTRUTOR_AGENT_PROVIDER', env('CONSTRUTOR_AI_PROVIDER', 'openai')),
        'model' => env('CONSTRUTOR_AGENT_MODEL', 'gpt-5.4-mini'),
        'explore_model' => env('CONSTRUTOR_AGENT_EXPLORE_MODEL', 'gpt-5.4-mini'),
        'max_steps' => (int) env('CONSTRUTOR_AGENT_MAX_STEPS', 40),
        'timeout' => (int) env('CONSTRUTOR_AGENT_TIMEOUT', 240),
        'queue' => env('CONSTRUTOR_AGENT_QUEUE', 'auto'),
    ],

    'default_render_mode' => env('CONSTRUTOR_DEFAULT_RENDER_MODE', 'codegen'),

    'allowed_api_prefix' => 'api/v1',

    'excluded_api_paths' => [
        '/api/v1/auth/token',
    ],

    'api_catalog_cache_key' => 'construtor.api_documentation',

    'provider' => env('CONSTRUTOR_AI_PROVIDER', 'openai'),
    'model' => env('CONSTRUTOR_AI_MODEL', 'gpt-4o-mini'),

    'limits' => [
        'max_messages_per_day' => (int) env('CONSTRUTOR_MAX_MESSAGES_PER_DAY', 200),
        'max_tokens_per_month' => (int) env('CONSTRUTOR_MAX_TOKENS_PER_MONTH', 500000),
    ],

    'layout_components' => [
        'page',
        'section',
        'grid',
        'card',
    ],

    'leaf_components' => [
        'heading',
        'text',
        'metric',
        'chart',
        'table',
        'filters',
        'form',
        'button',
        'emptyState',
    ],

    'forbidden_component_types' => [
        'custom',
        'code',
        'script',
        'html',
        'iframe',
        'eval',
    ],

    'menu_sections' => [
        'Início',
        'Cadastros',
        'Comercial',
        'Operação',
        'Financeiro',
        'Fiscal',
        'Atendimentos',
        'Relatórios',
        'Plataforma',
        'Configurações',
    ],

    'external' => [
        'timeout_seconds' => 15,
        'max_response_bytes' => 1_048_576,
        'require_https_in_production' => true,
    ],

    'suggestions' => [
        'Dashboard de contratos',
        'Equipamentos disponíveis',
        'Contratos vencendo',
        'Faturamento por cliente',
    ],

    'compile_function' => env('CONSTRUTOR_COMPILE_FUNCTION'),

    /**
     * Em testes PHPUnit, o esbuild por applyDeterministic deixa a suíte muito lenta.
     * Mantenha false no phpunit.xml; testes dedicados (ex.: CodegenV3Test) cobrem o bundle real.
     */
    'compile_in_tests' => filter_var(env('CONSTRUTOR_COMPILE_IN_TESTS', true), FILTER_VALIDATE_BOOL),

    'codegen' => [
        'template_first' => [
            'enabled' => filter_var(env('CONSTRUTOR_TEMPLATE_FIRST', true), FILTER_VALIDATE_BOOL),
            'before_ai' => filter_var(env('CONSTRUTOR_TEMPLATE_FIRST_BEFORE_AI', true), FILTER_VALIDATE_BOOL),
            'on_lambda' => filter_var(env('CONSTRUTOR_TEMPLATE_FIRST_ON_LAMBDA', true), FILTER_VALIDATE_BOOL),
        ],
        'max_compile_retries' => 5,
        'entry_file' => 'Page.tsx',
        'allowed_imports' => [
            'react',
            '@/utils/apiV1Client',
            '@/config/pagination',
            '@/utils/money',
            '@/utils/datetime',
            '@/utils/construtorOpenUrl',
            '@/utils/construtorDataQuality',
            '@/Components',
            '@/Components/*',
            '@/hooks/*',
            'highcharts',
            'highcharts-react-official',
        ],
        'forbidden_patterns' => [
            'eval',
            'Function(',
            'dangerouslySetInnerHTML',
            'window.confirm',
            'window.alert',
            'alert(',
            'fetch(',
            'axios.',
            'route(',
            'router.post',
            'router.delete',
            'router.put',
            '<script',
            'javascript:',
        ],
    ],

    'allowed_external_hosts' => array_filter(explode(',', env('CONSTRUTOR_ALLOWED_EXTERNAL_HOSTS', ''))),

    'allowed_internal_routes' => [
        'dashboard',
        'partners.index',
        'products.index',
    ],

    'schema_store' => [
        'table_prefix' => 'ext_',
        'max_tables_per_tenant' => (int) env('CONSTRUTOR_SCHEMA_MAX_TABLES', 50),
        'max_columns_per_table' => (int) env('CONSTRUTOR_SCHEMA_MAX_COLUMNS', 40),
        'slug_pattern' => '/^[a-z][a-z0-9_]*$/',
        'allowed_column_types' => [
            'string',
            'text',
            'integer',
            'decimal',
            'boolean',
            'date',
            'datetime',
            'uuid',
            'json',
        ],
        'allowed_fk_tables' => [
            'partners',
            'products',
            'users',
            'branches',
            'warehouses',
            'financial_titles',
            'commercial_documents',
        ],
        'artifacts_path' => 'construtor-schema',
        'disk' => env('CONSTRUTOR_SCHEMA_DISK', 'local'),
    ],
];
