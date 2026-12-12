<?php

use App\Construtor\Schema\PatchApplier;

it('appends actions column to table via appendColumn patch', function () {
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
                        ['field' => 'name', 'label' => 'Nome'],
                    ],
                    'dataSource' => ['api' => ['method' => 'GET', 'path' => '/api/v1/partners/leads']],
                ],
            ],
        ],
    ];

    $patched = PatchApplier::apply($schema, [
        'operations' => [
            [
                'action' => 'appendColumn',
                'id' => 'table-leads',
                'column' => [
                    'type' => 'actions',
                    'label' => 'Ações',
                    'actions' => [
                        [
                            'id' => 'edit',
                            'label' => 'Editar',
                            'action' => ['type' => 'editRow', 'uiKey' => 'showLeadForm', 'fields' => ['id', 'name']],
                        ],
                    ],
                ],
            ],
        ],
    ]);

    $columns = $patched['layout']['components'][0]['columns'];

    expect($columns)->toHaveCount(2)
        ->and($columns[1]['type'])->toBe('actions')
        ->and($columns[1]['actions'][0]['label'])->toBe('Editar');
});

it('updates row action confirm via updateRowAction patch', function () {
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

    $patched = PatchApplier::apply($schema, [
        'operations' => [
            [
                'action' => 'updateRowAction',
                'tableId' => 'table-leads',
                'actionId' => 'delete-lead',
                'changes' => ['action' => ['confirm' => 'Deseja excluir?']],
            ],
        ],
    ]);

    expect($patched['layout']['components'][0]['columns'][0]['actions'][0]['action']['confirm'])
        ->toBe('Deseja excluir?');
});
