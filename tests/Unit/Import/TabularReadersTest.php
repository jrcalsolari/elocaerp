<?php

use App\Support\Import\ImportFileException;
use App\Support\Import\ImportValueNormalizer;
use App\Support\Import\Readers\TabularFile;

/**
 * Monta um .xlsx mínimo: aba "Clientes" (strings compartilhadas, texto rico, data formatada, número grande)
 * e aba "Outra".
 */
function buildXlsx(): string
{
    $path = tempnam(sys_get_temp_dir(), 'xlsx-test-').'.xlsx';
    $zip = new ZipArchive;
    $zip->open($path, ZipArchive::CREATE);
    $zip->addFromString('xl/workbook.xml', '<?xml version="1.0"?><workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><sheets><sheet name="Clientes" sheetId="1" r:id="rId1"/><sheet name="Outra" sheetId="2" r:id="rId2"/></sheets></workbook>');
    $zip->addFromString('xl/_rels/workbook.xml.rels', '<?xml version="1.0"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Target="worksheets/sheet1.xml"/><Relationship Id="rId2" Target="/xl/worksheets/sheet2.xml"/></Relationships>');
    $zip->addFromString('xl/sharedStrings.xml', '<?xml version="1.0"?><sst xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><si><t>Nome</t></si><si><t>Nascimento</t></si><si><t>Documento</t></si><si><r><t>Ana </t></r><r><t>Souza</t></r></si></sst>');
    $zip->addFromString('xl/styles.xml', '<?xml version="1.0"?><styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><cellXfs><xf numFmtId="0"/><xf numFmtId="14"/></cellXfs></styleSheet>');
    $zip->addFromString('xl/worksheets/sheet1.xml', '<?xml version="1.0"?><worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><sheetData>'
        .'<row r="1"><c r="A1" t="s"><v>0</v></c><c r="B1" t="s"><v>1</v></c><c r="C1" t="s"><v>2</v></c></row>'
        .'<row r="3"><c r="A3" t="s"><v>3</v></c><c r="B3" s="1"><v>45292</v></c><c r="C3"><v>1.2345678000190E+13</v></c></row>'
        .'<row r="4"><c r="C4" t="inlineStr"><is><t>sem nome</t></is></c></row>'
        .'</sheetData></worksheet>');
    $zip->addFromString('xl/worksheets/sheet2.xml', '<?xml version="1.0"?><worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><sheetData><row r="1"><c r="A1" t="inlineStr"><is><t>X</t></is></c></row></sheetData></worksheet>');
    $zip->close();

    return $path;
}

test('lê xlsx com strings compartilhadas, texto rico, datas e números grandes, pulando linhas vazias', function () {
    $file = TabularFile::open(buildXlsx(), 'clientes.xlsx');

    expect($file->sheets())->toBe(['Clientes', 'Outra'])
        ->and($file->headers())->toBe(['Nome', 'Nascimento', 'Documento'])
        ->and(iterator_to_array($file->dataRows()))->toBe([
            3 => ['Ana Souza', '2024-01-01', '12345678000190'],
            4 => ['', '', 'sem nome'],
        ]);
});

test('lê outra aba quando escolhida', function () {
    expect(TabularFile::open(buildXlsx(), 'clientes.xlsx', 'Outra')->headers())->toBe(['X']);
});

test('lê CSV em Windows-1252 com ponto e vírgula e torna cabeçalhos únicos', function () {
    $path = tempnam(sys_get_temp_dir(), 'csv-test-');
    file_put_contents($path, mb_convert_encoding("Nome;Situação;Nome;\nJoão;Ativo;Outro;\n", 'Windows-1252', 'UTF-8'));

    $file = TabularFile::open($path, 'dados.csv');

    expect($file->headers())->toBe(['Nome', 'Situação', 'Nome (2)'])
        ->and(iterator_to_array($file->dataRows()))->toBe([2 => ['João', 'Ativo', 'Outro']]);
});

test('lê JSON embrulhado em "data", achatando objetos aninhados e listas', function () {
    $path = tempnam(sys_get_temp_dir(), 'json-test-');
    file_put_contents($path, json_encode(['data' => [
        ['nome' => 'A', 'endereco' => ['cidade' => 'Recife'], 'tags' => ['x', 'y'], 'ativo' => true],
        ['nome' => 'B', 'extra' => 1.5],
    ]]));

    $file = TabularFile::open($path, 'dados.json');

    expect($file->headers())->toBe(['nome', 'endereco.cidade', 'tags', 'ativo', 'extra'])
        ->and(iterator_to_array($file->dataRows()))->toBe([
            2 => ['A', 'Recife', 'x, y', 'true', ''],
            3 => ['B', '', '', '', '1.5'],
        ]);
});

test('recusa .xls antigo e JSON inválido com mensagem clara', function (string $name, string $contents, string $message) {
    $path = tempnam(sys_get_temp_dir(), 'bad-test-');
    file_put_contents($path, $contents);

    expect(fn () => TabularFile::open($path, $name)->headers())->toThrow(ImportFileException::class, $message);
})->with([
    'xls' => ['velho.xls', 'x', '.xls antigo'],
    'json' => ['quebrado.json', '{"a":', 'JSON inválido'],
]);

test('converte valores de planilha brasileira', function (string $type, string $raw, mixed $expected) {
    expect(ImportValueNormalizer::cast($raw, ['type' => $type, 'options' => [['value' => 'pj', 'label' => 'Pessoa jurídica']]])['value'])->toBe($expected);
})->with([
    ['number', 'R$ 1.234,56', 1234.56],
    ['number', '1,234.56', 1234.56],
    ['number', '1234.5', 1234.5],
    ['integer', '1.000', 1000],
    ['boolean', 'Sim', true],
    ['boolean', 'não', false],
    ['date', '05/03/2024', '2024-03-05'],
    ['date', '5/3/24', '2024-03-05'],
    ['date', '2024-03-05', '2024-03-05'],
    ['enum', 'pessoa jurídica', 'pj'],
    ['enum', 'PJ', 'pj'],
]);

test('aponta valor inválido em vez de converter errado', function (string $type, string $raw) {
    expect(ImportValueNormalizer::cast($raw, ['type' => $type, 'options' => [['value' => 'pj', 'label' => 'PJ']]])['error'])->not->toBeNull();
})->with([
    ['date', '31/02/2024'],
    ['boolean', 'talvez'],
    ['number', 'abc'],
    ['enum', 'pf'],
]);
