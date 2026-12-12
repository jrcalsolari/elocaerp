<?php

use App\Services\Platform\CsvImportMapper;
use App\Support\Import\ImportSchemaRegistry;

test('csv import mapper detecta delimitador ponto e vírgula', function () {
    $mapper = new CsvImportMapper;

    expect($mapper->detectDelimiter('Nome;Email;Documento'))->toBe(';')
        ->and($mapper->detectDelimiter('name,email,document'))->toBe(',');
});

test('csv import mapper aplica de/para de colunas', function () {
    $mapper = new CsvImportMapper;

    $header = ['Histórico', 'Valor', 'Vencimento'];
    $row = ['Aluguel', '100,50', '2026-03-15'];

    $mapped = $mapper->mapRow($header, $row, [
        'description' => 'Histórico',
        'amount' => 'Valor',
        'due_date' => 'Vencimento',
    ]);

    expect($mapped)->toBe([
        'description' => 'Aluguel',
        'amount' => '100,50',
        'due_date' => '2026-03-15',
    ]);
});

test('schema de importação usa rótulos em português', function () {
    $partners = ImportSchemaRegistry::fields('partners');
    $titles = ImportSchemaRegistry::fields('financial_titles');

    expect(collect($partners)->firstWhere('key', 'type')['label'])->toBe('Tipo (PF/PJ)')
        ->and(collect($titles)->firstWhere('key', 'type')['label'])->toBe('Tipo (receber / pagar)')
        ->and(collect($titles)->firstWhere('key', 'due_date')['label'])->toBe('Vencimento');
});
