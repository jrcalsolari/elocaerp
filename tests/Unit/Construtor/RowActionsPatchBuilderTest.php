<?php

use App\Construtor\Schema\RowActionsPatchBuilder;

it('adds edit and delete actions column to clientes schema', function () {
    $schema = [
        'name' => 'Cadastro de Clientes',
        'layout' => [
            'type' => 'page',
            'id' => 'page-root',
            'components' => [
                [
                    'id' => 'clients-table',
                    'type' => 'table',
                    'columns' => [
                        ['field' => 'name', 'label' => 'Nome'],
                    ],
                    'dataSource' => ['api' => ['method' => 'GET', 'path' => '/api/v1/partners/clients']],
                ],
                [
                    'id' => 'btn-new',
                    'type' => 'button',
                    'label' => 'Novo Cliente',
                    'action' => ['type' => 'toggleUi', 'key' => 'showClientForm'],
                ],
                [
                    'id' => 'client-form',
                    'type' => 'form',
                    'visibleWhen' => ['ui' => 'showClientForm'],
                    'fields' => [
                        ['id' => 'name', 'bindTo' => 'form.name', 'label' => 'Nome'],
                        ['id' => 'email', 'bindTo' => 'form.email', 'label' => 'E-mail'],
                    ],
                    'submit' => [
                        'action' => [
                            'api' => [
                                'method' => 'POST',
                                'path' => '/api/v1/partners/clients',
                                'body' => ['name' => '{{form.name}}', 'type' => 'pf'],
                            ],
                        ],
                    ],
                ],
            ],
        ],
    ];

    $patched = app(RowActionsPatchBuilder::class)->tryApply(
        'preciso de uma opção de editar e excluir um cliente',
        $schema,
    );

    expect($patched)->not->toBeNull();

    $table = collect($patched['layout']['components'])->firstWhere('id', 'clients-table');
    $actionsColumn = collect($table['columns'])->firstWhere('type', 'actions');

    expect($actionsColumn['actions'])->toHaveCount(2)
        ->and($actionsColumn['actions'][0]['action']['type'])->toBe('editRow')
        ->and($actionsColumn['actions'][1]['action']['api']['method'])->toBe('DELETE')
        ->and($actionsColumn['actions'][1]['action']['confirm'])->toContain('cliente');

    $form = collect($patched['layout']['components'])->firstWhere('id', 'client-form');

    expect(collect($form['fields'])->firstWhere('bindTo', 'form.id'))->not->toBeNull()
        ->and($form['submit']['action']['api']['update']['method'])->toBe('PATCH');
});
