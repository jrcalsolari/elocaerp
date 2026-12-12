<?php

use App\Support\PrintLayouts\PrintLayoutDesignIndex;
use App\Support\PrintLayouts\PrintLayoutDesignNormalizer;
use App\Support\PrintLayouts\PrintLayoutDesignPatchApplier;
use Illuminate\Support\Str;

test('add_block afterBlockId insere imediatamente apos o bloco ancora', function () {
    $anchorId = (string) Str::uuid();
    $design = PrintLayoutDesignNormalizer::normalize([
        'body' => [
            'blocks' => [
                [
                    'id' => 'box-1',
                    'type' => 'box',
                    'blocks' => [
                        [
                            'id' => $anchorId,
                            'type' => 'paragraph',
                            'runs' => [['type' => 'placeholder', 'path' => 'parceiro.nome']],
                        ],
                    ],
                ],
            ],
        ],
    ]);

    $next = PrintLayoutDesignPatchApplier::apply($design, [
        'operations' => [[
            'action' => 'add_block',
            'afterBlockId' => $anchorId,
            'block' => [
                'type' => 'paragraph',
                'runs' => [['type' => 'placeholder', 'path' => 'parceiro.endereco']],
            ],
        ]],
    ]);

    $kids = $next['body']['blocks'][0]['blocks'];
    expect($kids)->toHaveCount(2)
        ->and($kids[0]['id'])->toBe($anchorId)
        ->and($kids[1]['runs'][0]['path'] ?? null)->toBe('parceiro.endereco');
});

test('duplicate_block clona bloco com novo id', function () {
    $id = (string) Str::uuid();
    $design = PrintLayoutDesignNormalizer::normalize([
        'body' => [
            'blocks' => [
                [
                    'id' => $id,
                    'type' => 'paragraph',
                    'runs' => [['text' => 'Olá']],
                ],
            ],
        ],
    ]);

    $next = PrintLayoutDesignPatchApplier::apply($design, [
        'operations' => [[
            'action' => 'duplicate_block',
            'blockId' => $id,
        ]],
    ]);

    expect($next['body']['blocks'])->toHaveCount(2)
        ->and($next['body']['blocks'][0]['id'])->toBe($id)
        ->and($next['body']['blocks'][1]['id'])->not->toBe($id)
        ->and($next['body']['blocks'][1]['runs'][0]['text'] ?? null)->toBe('Olá');
});

test('design index lista paths e parent de blocos aninhados', function () {
    $childId = (string) Str::uuid();
    $design = PrintLayoutDesignNormalizer::normalize([
        'body' => [
            'blocks' => [
                [
                    'id' => 'box-1',
                    'type' => 'box',
                    'blocks' => [
                        [
                            'id' => $childId,
                            'type' => 'paragraph',
                            'runs' => [['type' => 'placeholder', 'path' => 'parceiro.nome']],
                        ],
                    ],
                ],
            ],
        ],
    ]);

    $index = PrintLayoutDesignIndex::summarize($design);
    $child = collect($index)->firstWhere('id', $childId);

    expect($child)->not->toBeNull()
        ->and($child['parentId'])->toBe('box-1')
        ->and($child['paths'])->toContain('parceiro.nome');
});
