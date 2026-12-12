<?php

use App\Construtor\Validation\SchemaCoherenceValidator;

it('detects hidden form without toggle button', function () {
    $errors = app(SchemaCoherenceValidator::class)->validate([
        'name' => 'Teste',
        'layout' => [
            'type' => 'page',
            'id' => 'page-root',
            'components' => [
                [
                    'id' => 'form-1',
                    'type' => 'form',
                    'visibleWhen' => ['ui' => 'showForm'],
                    'fields' => [],
                    'submit' => ['label' => 'Salvar', 'action' => ['api' => ['method' => 'POST', 'path' => '/api/v1/partners/clients', 'body' => []]]],
                ],
            ],
        ],
    ]);

    expect($errors)->not->toBeEmpty();
});

it('detects invalid table column fields', function () {
    $errors = app(SchemaCoherenceValidator::class)->validate([
        'name' => 'Produtos',
        'layout' => [
            'type' => 'page',
            'id' => 'page-root',
            'components' => [
                [
                    'id' => 'table',
                    'type' => 'table',
                    'dataSource' => ['api' => ['method' => 'GET', 'path' => '/api/v1/products']],
                    'columns' => [
                        ['field' => 'price', 'label' => 'Preço'],
                    ],
                ],
            ],
        ],
    ]);

    expect($errors)->not->toBeEmpty();
});

it('passes aligned button and hidden form keys', function () {
    $errors = app(SchemaCoherenceValidator::class)->validate([
        'name' => 'Leads',
        'layout' => [
            'type' => 'page',
            'id' => 'page-root',
            'components' => [
                [
                    'id' => 'btn',
                    'type' => 'button',
                    'label' => 'Novo Lead',
                    'action' => ['type' => 'toggleUi', 'key' => 'showLeadForm'],
                ],
                [
                    'id' => 'form',
                    'type' => 'form',
                    'visibleWhen' => ['ui' => 'showLeadForm'],
                    'fields' => [],
                    'submit' => ['label' => 'Salvar', 'action' => ['api' => ['method' => 'POST', 'path' => '/api/v1/partners/leads', 'body' => []]]],
                ],
            ],
        ],
    ]);

    expect($errors)->toBeEmpty();
});

it('allows actions column with row buttons', function () {
    $errors = app(SchemaCoherenceValidator::class)->validate([
        'name' => 'Leads',
        'layout' => [
            'type' => 'page',
            'id' => 'page-root',
            'components' => [
                [
                    'id' => 'table',
                    'type' => 'table',
                    'dataSource' => ['api' => ['method' => 'GET', 'path' => '/api/v1/partners/leads']],
                    'columns' => [
                        ['field' => 'name', 'label' => 'Nome'],
                        [
                            'type' => 'actions',
                            'label' => 'Ações',
                            'actions' => [
                                [
                                    'id' => 'delete',
                                    'label' => 'Excluir',
                                    'action' => [
                                        'type' => 'api',
                                        'api' => ['method' => 'DELETE', 'path' => '/api/v1/partners/leads/{{row.id}}'],
                                    ],
                                ],
                            ],
                        ],
                    ],
                ],
            ],
        ],
    ]);

    expect($errors)->toBeEmpty();
});
