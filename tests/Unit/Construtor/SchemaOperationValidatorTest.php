<?php

use App\Construtor\Schema\SchemaOperationValidator;

it('rejects create_table with core slug partners', function () {
    $validator = app(SchemaOperationValidator::class);

    $errors = $validator->validate([
        [
            'action' => 'create_table',
            'slug' => 'partners',
            'label' => 'Parceiros',
            'columns' => [
                ['name' => 'name', 'type' => 'string', 'required' => true, 'comment' => 'Nome'],
            ],
        ],
    ]);

    expect($errors)->not->toBeEmpty()
        ->and(implode(' ', $errors))->toContain('reservado');
});

it('rejects invalid column types and fk targets', function () {
    $validator = app(SchemaOperationValidator::class);

    $errors = $validator->validate([
        [
            'action' => 'create_table',
            'slug' => 'obras',
            'label' => 'Obras',
            'columns' => [
                ['name' => 'payload', 'type' => 'blob', 'comment' => 'Invalido'],
                ['name' => 'doc_id', 'type' => 'uuid', 'fk' => 'commercial_documents.id', 'comment' => 'Doc'],
            ],
        ],
    ]);

    expect($errors)->not->toBeEmpty();
});

it('accepts valid create_table operation', function () {
    $validator = app(SchemaOperationValidator::class);

    $errors = $validator->validate([
        [
            'action' => 'create_table',
            'slug' => 'obras',
            'label' => 'Obras',
            'columns' => [
                ['name' => 'name', 'type' => 'string', 'required' => true, 'comment' => 'Nome da obra'],
                ['name' => 'partner_id', 'type' => 'uuid', 'nullable' => true, 'fk' => 'partners.id', 'comment' => 'Cliente'],
            ],
        ],
    ]);

    expect($errors)->toBeEmpty();
});

it('accepts financial_titles fk and ext slug references in same batch', function () {
    $validator = app(SchemaOperationValidator::class);

    $errors = $validator->validate([
        [
            'action' => 'create_table',
            'slug' => 'cr_kanban_columns',
            'label' => 'Colunas Kanban',
            'columns' => [
                ['name' => 'title', 'type' => 'string', 'required' => true, 'comment' => 'Nome'],
                ['name' => 'position', 'type' => 'integer', 'required' => true, 'comment' => 'Ordem'],
            ],
        ],
        [
            'action' => 'create_table',
            'slug' => 'cr_kanban_cards',
            'label' => 'Cards Kanban',
            'columns' => [
                ['name' => 'financial_title_id', 'type' => 'uuid', 'required' => true, 'fk' => 'financial_titles.id', 'comment' => 'Título'],
                ['name' => 'column_id', 'type' => 'uuid', 'required' => true, 'fk' => 'cr_kanban_columns.id', 'comment' => 'Coluna'],
                ['name' => 'position', 'type' => 'integer', 'required' => true, 'comment' => 'Ordem'],
            ],
        ],
    ]);

    expect($errors)->toBeEmpty();
});
