<?php

use App\Support\PrintLayouts\PrintLayoutStructuredNormalizer;

it('normalizes envelope with patchJson string', function () {
    $result = PrintLayoutStructuredNormalizer::normalize([
        'assistantMessage' => 'Ok',
        'mode' => 'patch',
        'impossible' => false,
        'impossibleReason' => '',
        'designJson' => '',
        'patchJson' => json_encode([
            'operations' => [
                ['action' => 'add_block', 'afterBlockId' => 'a', 'block' => ['type' => 'paragraph']],
            ],
        ]),
    ]);

    expect($result)->not->toBeNull()
        ->and($result['mode'])->toBe('patch')
        ->and($result['patch']['operations'])->toHaveCount(1);
});

it('normalizes top-level operations without mode', function () {
    $result = PrintLayoutStructuredNormalizer::normalize([
        'operations' => [
            ['action' => 'update_block', 'blockId' => 'x', 'props' => ['align' => 'left']],
        ],
    ]);

    expect($result)->not->toBeNull()
        ->and($result['mode'])->toBe('patch')
        ->and($result['patch']['operations'][0]['action'])->toBe('update_block');
});

it('recovers JSON from markdown fence in text', function () {
    $result = PrintLayoutStructuredNormalizer::normalize([], <<<'TXT'
Aqui está o patch:
```json
{"mode":"patch","assistantMessage":"Endereço adicionado","impossible":false,"impossibleReason":"","designJson":"","patchJson":"{\"operations\":[{\"action\":\"add_block\"}]}"}
```
TXT);

    expect($result)->not->toBeNull()
        ->and($result['mode'])->toBe('patch')
        ->and($result['assistantMessage'])->toBe('Endereço adicionado')
        ->and($result['patch']['operations'])->toHaveCount(1);
});

it('accepts patchJson already decoded as array', function () {
    $result = PrintLayoutStructuredNormalizer::normalize([
        'mode' => 'patch',
        'assistantMessage' => 'Feito',
        'patchJson' => [
            'operations' => [['action' => 'delete_block', 'blockId' => 'z']],
        ],
    ]);

    expect($result['patch']['operations'][0]['blockId'])->toBe('z');
});

it('returns null for empty garbage', function () {
    expect(PrintLayoutStructuredNormalizer::normalize([], 'olá mundo'))->toBeNull();
});
