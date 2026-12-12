<?php

/**
 * Valida a fixture HTML usada no importador de colar (wordPasteImporter.js).
 * O parser roda no browser; aqui garantimos que a fixture permanece válida e sanitizável.
 */
test('fixture de colar Word contém estrutura esperada', function () {
    $path = base_path('tests/fixtures/print-layouts/word-paste-sample.html');
    expect($path)->toBeReadableFile();

    $html = file_get_contents($path);

    expect($html)->toContain('Fatura de exemplo');
    expect($html)->toContain('<table');
    expect($html)->toContain('{{parceiro.nome}}');
    expect($html)->not->toContain('<script');
});
