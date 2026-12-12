<?php

use App\Support\Export\ExportColumnResolver;

test('resolve all_columns flag retorna todas as keys', function () {
    $available = [
        ['key' => 'name', 'label' => 'Nome'],
        ['key' => 'email', 'label' => 'E-mail'],
    ];

    $resolved = (new ExportColumnResolver)->resolve($available, [], true);

    expect($resolved)->toBe(['name', 'email']);
});

test('resolve pedido todas as colunas em linguagem natural', function () {
    $available = [
        ['key' => 'name', 'label' => 'Nome'],
        ['key' => 'email', 'label' => 'E-mail'],
    ];

    $resolved = (new ExportColumnResolver)->resolve($available, ['todas as colunas']);

    expect($resolved)->toBe(['name', 'email']);
});

test('resolve sim como todas as colunas', function () {
    $available = [
        ['key' => 'name', 'label' => 'Nome'],
        ['key' => 'status', 'label' => 'Situação'],
    ];

    $resolved = (new ExportColumnResolver)->resolve($available, ['sim']);

    expect($resolved)->toBe(['name', 'status']);
});

test('resolve rótulos em português para keys', function () {
    $available = [
        ['key' => 'name', 'label' => 'Nome'],
        ['key' => 'email', 'label' => 'E-mail'],
        ['key' => 'document', 'label' => 'Documento'],
    ];

    $resolved = (new ExportColumnResolver)->resolve($available, ['Nome', 'E-mail', 'Documento']);

    expect($resolved)->toBe(['name', 'email', 'document']);
});
