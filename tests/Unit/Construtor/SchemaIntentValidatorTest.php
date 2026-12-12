<?php

use App\Construtor\Validation\SchemaIntentValidator;

it('detects availability calendar path', function () {
    $entity = app(SchemaIntentValidator::class)->detectEntity('painel de disponibilidade de produtos');

    expect($entity['path'] ?? null)->toBe('/api/v1/availability/calendar');
});

it('detects rental returns before rental leases in message', function () {
    $entity = app(SchemaIntentValidator::class)->detectEntity('listagem de retornos de locação');

    expect($entity)->not->toBeNull()
        ->and($entity['path'])->toBe('/api/v1/rental-returns');
});

it('requires delete confirm in actions column when user asks for it', function () {
    $schema = [
        'name' => 'Leads',
        'layout' => [
            'type' => 'page',
            'id' => 'page-root',
            'components' => [
                [
                    'id' => 'table-leads',
                    'type' => 'table',
                    'columns' => [['field' => 'name', 'label' => 'Nome']],
                    'dataSource' => ['api' => ['method' => 'GET', 'path' => '/api/v1/partners/leads']],
                ],
            ],
        ],
    ];

    $errors = app(SchemaIntentValidator::class)->validate(
        'quando clicar no excluir quero ter uma confirmação antes',
        $schema,
    );

    expect($errors)->not->toBeEmpty();
});

it('passes when delete action has confirm', function () {
    $schema = [
        'name' => 'Leads',
        'layout' => [
            'type' => 'page',
            'id' => 'page-root',
            'components' => [
                [
                    'id' => 'table-leads',
                    'type' => 'table',
                    'columns' => [
                        [
                            'type' => 'actions',
                            'label' => 'Ações',
                            'actions' => [
                                [
                                    'id' => 'delete-lead',
                                    'label' => 'Excluir',
                                    'action' => [
                                        'type' => 'api',
                                        'confirm' => 'Deseja excluir?',
                                        'api' => ['method' => 'DELETE', 'path' => '/api/v1/partners/leads/{{row.id}}'],
                                    ],
                                ],
                            ],
                        ],
                    ],
                    'dataSource' => ['api' => ['method' => 'GET', 'path' => '/api/v1/partners/leads']],
                ],
            ],
        ],
    ];

    $errors = app(SchemaIntentValidator::class)->validate(
        'quando clicar no excluir quero ter uma confirmação antes',
        $schema,
    );

    expect($errors)->toBeEmpty();
});

it('detects when delete confirm is already configured', function () {
    $schema = [
        'name' => 'Leads',
        'layout' => [
            'type' => 'page',
            'id' => 'page-root',
            'components' => [
                [
                    'id' => 'table-leads',
                    'type' => 'table',
                    'columns' => [
                        [
                            'type' => 'actions',
                            'actions' => [
                                [
                                    'id' => 'delete-lead',
                                    'action' => [
                                        'type' => 'api',
                                        'confirm' => 'Deseja excluir?',
                                        'api' => ['method' => 'DELETE', 'path' => '/api/v1/partners/leads/{{row.id}}'],
                                    ],
                                ],
                            ],
                        ],
                    ],
                    'dataSource' => ['api' => ['method' => 'GET', 'path' => '/api/v1/partners/leads']],
                ],
            ],
        ],
    ];

    $validator = app(SchemaIntentValidator::class);

    expect($validator->isAlreadySatisfied('quando clicar no excluir quero ter uma confirmação antes', $schema))->toBeTrue()
        ->and($validator->validate('quando clicar no excluir quero ter uma confirmação antes', $schema))->toBeEmpty();
});

it('requires row actions when user asks to edit and delete cliente', function () {
    $schema = [
        'name' => 'Clientes',
        'layout' => [
            'type' => 'page',
            'id' => 'page-root',
            'components' => [
                [
                    'id' => 'clients-table',
                    'type' => 'table',
                    'columns' => [['field' => 'name', 'label' => 'Nome']],
                    'dataSource' => ['api' => ['method' => 'GET', 'path' => '/api/v1/partners/clients']],
                ],
            ],
        ],
    ];

    $errors = app(SchemaIntentValidator::class)->validate(
        'preciso de uma opção de editar e excluir um cliente',
        $schema,
    );

    expect($errors)->toHaveCount(2);
});

it('detects financial titles entity from dashboard wording', function () {
    $detected = app(SchemaIntentValidator::class)->detectEntity(
        'crie uma dashboard do financeiro contendo documentos a pagar e a receber',
    );

    expect($detected['path'] ?? null)->toBe('/api/v1/financial-titles');
});

it('maps visitas to field visits not services', function () {
    $detected = app(SchemaIntentValidator::class)->detectEntity('dashboard de visitas de campo por técnico');

    expect($detected['path'] ?? null)->toBe('/api/v1/field/visits');
});

it('maps ordem de serviço before generic serviço', function () {
    $detected = app(SchemaIntentValidator::class)->detectEntity('preciso listar ordem de serviço aberta');

    expect($detected['type'] ?? null)->toBe('service_order')
        ->and($detected['path'] ?? null)->toBe('/api/v1/commercial-documents');
});
