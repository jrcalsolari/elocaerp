<?php

use App\Construtor\Agents\ConstrutorBuilderAgent;

/**
 * @param  array<int, array<string, mixed>>  $responses
 */
function fakeConstrutorAgent(array ...$responses): void
{
    if ($responses === []) {
        ConstrutorBuilderAgent::fake([]);

        return;
    }

    $index = 0;
    $last = $responses[array_key_last($responses)];

    ConstrutorBuilderAgent::fake(function () use ($responses, &$index, $last) {
        $payload = $responses[$index] ?? $last;
        $index++;

        return $payload;
    });
}

/**
 * @param  array<string, mixed>  $schema
 * @return array<string, mixed>
 */
function construtorAgentCreateResponse(array $schema, string $message = 'Pronto.'): array
{
    return [
        'assistantMessage' => $message,
        'mode' => 'create',
        'impossible' => false,
        'schemaJson' => json_encode($schema, JSON_THROW_ON_ERROR),
    ];
}

/**
 * @param  array<string, mixed>  $patch
 * @return array<string, mixed>
 */
function construtorAgentPatchResponse(array $patch, string $message = 'Atualizei a tela conforme solicitado.'): array
{
    return [
        'assistantMessage' => $message,
        'mode' => 'patch',
        'impossible' => false,
        'patchJson' => json_encode($patch, JSON_THROW_ON_ERROR),
    ];
}

/**
 * @return array<string, mixed>
 */
function construtorContractsTableSchema(): array
{
    return [
        'name' => 'Contratos vencendo',
        'layout' => [
            'type' => 'page',
            'id' => 'page-root',
            'components' => [
                ['id' => 'page-heading', 'type' => 'heading', 'text' => 'Contratos vencendo', 'level' => 1],
                [
                    'id' => 'contracts-table',
                    'type' => 'table',
                    'dataSource' => [
                        'api' => [
                            'method' => 'GET',
                            'path' => '/api/v1/commercial-documents',
                            'query' => ['per_page' => 15],
                        ],
                    ],
                    'columns' => [
                        ['field' => 'number', 'label' => 'Contrato'],
                        ['field' => 'status', 'label' => 'Status'],
                    ],
                    'pagination' => true,
                ],
            ],
        ],
    ];
}

/**
 * @return array<string, mixed>
 */
function construtorCommercialDashboardSchema(): array
{
    $metric = fn (string $id, string $label, string $path) => [
        'id' => $id,
        'type' => 'metric',
        'label' => $label,
        'dataSource' => [
            'api' => [
                'method' => 'GET',
                'path' => $path,
                'query' => ['per_page' => 1],
            ],
        ],
        'aggregation' => ['type' => 'count'],
    ];

    return [
        'name' => 'Painel comercial',
        'layout' => [
            'type' => 'page',
            'id' => 'page-root',
            'components' => [
                ['id' => 'page-heading', 'type' => 'heading', 'text' => 'Painel comercial', 'level' => 1],
                [
                    'id' => 'metrics-grid',
                    'type' => 'grid',
                    'columns' => 2,
                    'components' => [
                        $metric('metric-rentals', 'Locações ativas', '/api/v1/commercial-documents'),
                        $metric('metric-quotes', 'Orçamentos pendentes', '/api/v1/commercial-documents'),
                        $metric('metric-value', 'Valor em locações', '/api/v1/financial-titles'),
                        $metric('metric-clients', 'Clientes ativos', '/api/v1/partners/clients'),
                    ],
                ],
                [
                    'id' => 'contracts-table',
                    'type' => 'table',
                    'title' => 'Contratos vencendo',
                    'dataSource' => [
                        'api' => [
                            'method' => 'GET',
                            'path' => '/api/v1/commercial-documents',
                            'query' => ['per_page' => 15],
                        ],
                    ],
                    'columns' => [
                        ['field' => 'number', 'label' => 'Contrato'],
                    ],
                    'pagination' => true,
                ],
            ],
        ],
    ];
}

/**
 * @return array<string, mixed>
 */
function construtorClientRegistrationSchema(): array
{
    return [
        'name' => 'Cadastro de clientes',
        'layout' => [
            'type' => 'page',
            'id' => 'page-root',
            'components' => [
                ['id' => 'page-heading', 'type' => 'heading', 'text' => 'Cadastro de clientes', 'level' => 1],
                [
                    'id' => 'client-form',
                    'type' => 'form',
                    'title' => 'Novo cliente',
                    'columns' => 2,
                    'fields' => [
                        ['id' => 'name', 'type' => 'text', 'label' => 'Nome', 'bindTo' => 'form.name', 'required' => true],
                        ['id' => 'email', 'type' => 'email', 'label' => 'E-mail', 'bindTo' => 'form.email'],
                        ['id' => 'phone', 'type' => 'text', 'label' => 'Telefone', 'bindTo' => 'form.phone'],
                        ['id' => 'document', 'type' => 'text', 'label' => 'CPF', 'bindTo' => 'form.document'],
                    ],
                    'submit' => [
                        'label' => 'Salvar cliente',
                        'action' => [
                            'api' => [
                                'method' => 'POST',
                                'path' => '/api/v1/partners/clients',
                                'body' => [
                                    'type' => 'pf',
                                    'name' => '{{form.name}}',
                                    'email' => '{{form.email}}',
                                    'document' => '{{form.document}}',
                                ],
                            ],
                        ],
                    ],
                ],
                [
                    'id' => 'clients-table',
                    'type' => 'table',
                    'title' => 'Clientes recentes',
                    'dataSource' => [
                        'api' => [
                            'method' => 'GET',
                            'path' => '/api/v1/partners/clients',
                            'query' => ['per_page' => 15],
                        ],
                    ],
                    'columns' => [
                        ['field' => 'name', 'label' => 'Nome'],
                        ['field' => 'email', 'label' => 'E-mail'],
                    ],
                    'pagination' => true,
                ],
            ],
        ],
    ];
}

/**
 * @return array<string, mixed>
 */
function construtorClientListLayoutSchema(): array
{
    return [
        'name' => 'Cadastro de clientes',
        'layout' => [
            'type' => 'page',
            'id' => 'page-root',
            'components' => [
                ['id' => 'page-heading', 'type' => 'heading', 'text' => 'Cadastro de clientes', 'level' => 1],
                [
                    'id' => 'client-filters',
                    'type' => 'filters',
                    'fields' => [
                        ['id' => 'search', 'type' => 'text', 'label' => 'Buscar', 'bindTo' => 'filters.search'],
                    ],
                ],
                [
                    'id' => 'new-client-button',
                    'type' => 'button',
                    'label' => 'Novo cliente',
                    'variant' => 'primary',
                    'action' => ['type' => 'setUi', 'key' => 'showClientForm', 'value' => true],
                ],
                [
                    'id' => 'client-form',
                    'type' => 'form',
                    'title' => 'Novo cliente',
                    'visibleWhen' => ['ui' => 'showClientForm'],
                    'fields' => [
                        ['id' => 'name', 'type' => 'text', 'label' => 'Nome', 'bindTo' => 'form.name', 'required' => true],
                    ],
                    'submit' => [
                        'label' => 'Salvar',
                        'action' => [
                            'api' => [
                                'method' => 'POST',
                                'path' => '/api/v1/partners/clients',
                                'body' => ['type' => 'pf', 'name' => '{{form.name}}'],
                            ],
                        ],
                    ],
                ],
                [
                    'id' => 'clients-table',
                    'type' => 'table',
                    'dataSource' => [
                        'api' => [
                            'method' => 'GET',
                            'path' => '/api/v1/partners/clients',
                            'query' => ['per_page' => 15],
                        ],
                    ],
                    'columns' => [['field' => 'name', 'label' => 'Nome']],
                    'pagination' => true,
                ],
            ],
        ],
    ];
}
