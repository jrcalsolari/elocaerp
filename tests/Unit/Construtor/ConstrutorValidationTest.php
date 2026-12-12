<?php

use App\Construtor\Binding\BindingParser;
use App\Construtor\Catalog\OperationDefinition;
use App\Construtor\Runtime\ExternalHttpExecutor;
use App\Construtor\Validation\SchemaValidator;
use App\Construtor\Validation\SecurityValidator;
use App\Models\ConstrutorConnection;

it('validates schema requires page layout', function () {
    $validator = new SchemaValidator;

    $errors = $validator->validate(['name' => 'Sem layout']);

    expect($errors)->not->toBeEmpty();
});

it('rejects unknown component types in security validator', function () {
    $validator = new SecurityValidator;

    $errors = $validator->validate([
        'name' => 'Teste',
        'layout' => [
            'type' => 'page',
            'id' => 'page-root',
            'components' => [
                ['id' => 'x', 'type' => 'script', 'text' => 'alert(1)'],
            ],
        ],
    ]);

    expect($errors)->not->toBeEmpty();
});

it('binding parser resolves allowed references only', function () {
    $value = BindingParser::resolve('{{row.customer.name}}', [
        'row' => ['customer' => ['name' => 'Empresa A']],
    ]);

    expect($value)->toBe('Empresa A');
});

it('binding parser rejects disallowed roots', function () {
    expect(fn () => BindingParser::resolve('{{process.env}}', []))
        ->toThrow(InvalidArgumentException::class);
});

it('rejects external url ssrf targets', function () {
    expect(fn () => (new ExternalHttpExecutor)->execute(
        OperationDefinition::external(
            operation: 'external.test.list',
            connectionId: 'test',
            name: 'list',
            description: 'test',
            method: 'GET',
            path: '/',
            permission: 'construtor.connections.manage',
            filters: [],
            responseFields: [],
        ),
        new ConstrutorConnection([
            'base_url' => 'http://127.0.0.1',
            'allowed_operations' => [['name' => 'list', 'method' => 'GET', 'path' => '/']],
            'auth_type' => 'bearer',
            'credentials' => ['token' => 'x'],
        ]),
    ))->toThrow(InvalidArgumentException::class);
});
