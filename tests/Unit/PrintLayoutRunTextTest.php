<?php

use App\Support\PrintLayouts\PrintLayoutRunText;

test('join insere espaco entre tokens colados', function () {
    expect(PrintLayoutRunText::join(['Total', 'R$ 1.550,00']))->toBe('Total R$ 1.550,00');
    expect(PrintLayoutRunText::join(['Emissão', '30/08/2026']))->toBe('Emissão 30/08/2026');
    expect(PrintLayoutRunText::join(['Total ', 'R$ 10']))->toBe('Total R$ 10');
    expect(PrintLayoutRunText::join(['Item', ',', '2']))->toBe('Item, 2');
});

test('withSoftSpaces separa texto e placeholder', function () {
    $runs = PrintLayoutRunText::withSoftSpaces([
        ['text' => 'Total', 'bold' => true, 'fontSizePt' => 14],
        ['type' => 'placeholder', 'path' => 'totais.total'],
    ]);

    expect($runs)->toHaveCount(3);
    expect($runs[1]['text'] ?? null)->toBe(' ');
    expect($runs[2]['type'] ?? null)->toBe('placeholder');
});
