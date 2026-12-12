<?php

use App\Construtor\Schema\SchemaRefinementPatchBuilder;

it('updates heading title from quoted phrase', function () {
    $schema = [
        'layout' => [
            'components' => [
                ['id' => 'page-heading', 'type' => 'heading', 'text' => 'Antigo', 'level' => 1],
            ],
        ],
    ];

    $patched = app(SchemaRefinementPatchBuilder::class)->tryApply(
        'Altere o título principal para "Dashboard Comercial Executivo"',
        $schema,
    );

    expect($patched['layout']['components'][0]['text'])->toBe('Dashboard Comercial Executivo');
});

it('sets form columns to one for mobile prompts', function () {
    $schema = [
        'layout' => [
            'components' => [
                ['id' => 'client-form', 'type' => 'form', 'columns' => 2, 'fields' => []],
            ],
        ],
    ];

    $patched = app(SchemaRefinementPatchBuilder::class)->tryApply(
        'Deixe a tela responsiva para mobile, um campo por linha no celular',
        $schema,
    );

    expect($patched['layout']['components'][0]['columns'])->toBe(1);
});
