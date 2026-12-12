<?php

use App\Enums\PrintDocumentType;
use App\Support\PrintLayouts\PrintLayoutDesignHealer;
use App\Support\PrintLayouts\PrintLayoutDesignNormalizer;
use App\Support\PrintLayouts\PrintLayoutDesignPatchApplier;
use App\Support\PrintLayouts\PrintLayoutDesignValidator;

function basePrintDesign(): array
{
    return PrintLayoutDesignNormalizer::normalize([
        'body' => [
            'blocks' => [
                [
                    'id' => 'block-title',
                    'type' => 'paragraph',
                    'align' => 'left',
                    'runs' => [
                        [
                            'text' => 'Título',
                            'bold' => true,
                            'italic' => false,
                            'underline' => false,
                            'strike' => false,
                            'color' => '#111827',
                            'background' => null,
                            'fontFamily' => 'Arial',
                            'fontSizePt' => 14,
                            'link' => null,
                        ],
                    ],
                ],
            ],
        ],
    ]);
}

test('patch add_block adiciona bloco no rodapé', function () {
    $design = basePrintDesign();

    $next = PrintLayoutDesignPatchApplier::apply($design, [
        'operations' => [
            [
                'action' => 'add_block',
                'region' => 'footer',
                'variant' => 'default',
                'block' => [
                    'type' => 'signature',
                    'label' => 'Assinatura',
                    'namePlaceholder' => '{{parceiro.nome}}',
                ],
            ],
        ],
    ]);

    $footerBlocks = $next['footer']['default']['blocks'];
    expect($footerBlocks)->toHaveCount(1)
        ->and($footerBlocks[0]['type'])->toBe('signature')
        ->and($footerBlocks[0]['id'])->not->toBeEmpty();
});

test('patch remove_block remove bloco pelo id', function () {
    $design = basePrintDesign();

    $next = PrintLayoutDesignPatchApplier::apply($design, [
        'operations' => [
            ['action' => 'remove_block', 'blockId' => 'block-title'],
        ],
    ]);

    expect($next['body']['blocks'])->toBeEmpty();
});

test('patch update_block altera propriedades', function () {
    $design = basePrintDesign();

    $next = PrintLayoutDesignPatchApplier::apply($design, [
        'operations' => [
            [
                'action' => 'update_block',
                'blockId' => 'block-title',
                'changes' => ['align' => 'center'],
            ],
        ],
    ]);

    expect($next['body']['blocks'][0]['align'])->toBe('center');
});

test('patch move_block move entre regiões', function () {
    $design = basePrintDesign();

    $next = PrintLayoutDesignPatchApplier::apply($design, [
        'operations' => [
            [
                'action' => 'move_block',
                'blockId' => 'block-title',
                'toRegion' => 'header',
                'toVariant' => 'default',
                'toIndex' => 0,
            ],
        ],
    ]);

    expect($next['body']['blocks'])->toBeEmpty()
        ->and($next['header']['default']['blocks'])->toHaveCount(1)
        ->and($next['header']['default']['blocks'][0]['id'])->toBe('block-title');
});

test('patch set_page atualiza margens', function () {
    $design = basePrintDesign();

    $next = PrintLayoutDesignPatchApplier::apply($design, [
        'operations' => [
            [
                'action' => 'set_page',
                'page' => ['margin' => ['topMm' => 15]],
            ],
        ],
    ]);

    expect($next['page']['margin']['topMm'])->toBe(15)
        ->and($next['page']['margin']['leftMm'])->toBe(20.0);
});

test('patch apply_theme restiliza tipografia e tabelas', function () {
    $design = basePrintDesign();
    $design['body']['blocks'][] = [
        'id' => 'block-table',
        'type' => 'table',
        'dataSource' => 'items',
        'showHeader' => true,
        'zebra' => false,
        'borders' => true,
        'columns' => [
            ['label' => 'Desc', 'field' => 'descricao', 'widthPct' => 100, 'align' => 'left', 'format' => 'text'],
        ],
        'rows' => [],
    ];

    $next = PrintLayoutDesignPatchApplier::apply($design, [
        'operations' => [
            [
                'action' => 'apply_theme',
                'theme' => [
                    'primaryColor' => '#0f766e',
                    'fontFamily' => 'Georgia',
                    'tableZebra' => true,
                    'compact' => true,
                ],
            ],
        ],
    ]);

    expect($next['page']['margin']['topMm'])->toBe(12)
        ->and($next['body']['blocks'][0]['runs'][0]['fontFamily'])->toBe('Georgia')
        ->and($next['body']['blocks'][1]['zebra'])->toBeTrue();
});

test('patch restyle_region e clear_region', function () {
    $design = basePrintDesign();

    $styled = PrintLayoutDesignPatchApplier::apply($design, [
        'operations' => [
            [
                'action' => 'restyle_region',
                'region' => 'body',
                'runStyle' => ['color' => '#b91c1c'],
            ],
        ],
    ]);

    expect($styled['body']['blocks'][0]['runs'][0]['color'])->toBe('#b91c1c');

    $cleared = PrintLayoutDesignPatchApplier::apply($styled, [
        'operations' => [
            ['action' => 'clear_region', 'region' => 'body'],
        ],
    ]);

    expect($cleared['body']['blocks'])->toBeEmpty();
});

test('healer normaliza fonte inválida e remove placeholder fora do catálogo', function () {
    $design = PrintLayoutDesignNormalizer::normalize([
        'body' => [
            'blocks' => [
                [
                    'id' => 'x',
                    'type' => 'paragraph',
                    'runs' => [
                        ['text' => 'Oi', 'fontFamily' => 'Comic Sans', 'fontSizePt' => 11, 'color' => '#111', 'bold' => false, 'italic' => false, 'underline' => false, 'strike' => false, 'background' => null, 'link' => null],
                        ['type' => 'placeholder', 'path' => 'campo.fantasma'],
                        ['type' => 'placeholder', 'path' => 'parceiro.nome'],
                    ],
                ],
            ],
        ],
    ]);

    $result = PrintLayoutDesignHealer::heal($design, ['parceiro.nome']);

    expect($result['design']['body']['blocks'][0]['runs'])->toHaveCount(2)
        ->and($result['design']['body']['blocks'][0]['runs'][0]['fontFamily'])->toBe('Arial')
        ->and($result['design']['body']['blocks'][0]['runs'][1]['path'])->toBe('parceiro.nome')
        ->and($result['warnings'])->not->toBeEmpty();
});

test('normalizer aceita box columns banner absolute e customHtml', function () {
    $design = PrintLayoutDesignNormalizer::normalize([
        'page' => [
            'headerBand' => ['fill' => '#1e3a5f', 'heightMm' => 6],
            'background' => '#f8fafc',
        ],
        'body' => [
            'blocks' => [
                [
                    'id' => 'cols-1',
                    'type' => 'columns',
                    'gapMm' => 4,
                    'columns' => [
                        [
                            'widthPct' => 50,
                            'blocks' => [
                                [
                                    'id' => 'box-1',
                                    'type' => 'box',
                                    'fill' => '#fff',
                                    'radiusMm' => 2,
                                    'shadow' => ['enabled' => true],
                                    'blocks' => [
                                        [
                                            'id' => 'p-nested',
                                            'type' => 'paragraph',
                                            'runs' => [['text' => 'Dentro', 'fontFamily' => 'Arial', 'fontSizePt' => 11, 'color' => '#111', 'bold' => false, 'italic' => false, 'underline' => false, 'strike' => false, 'background' => null, 'link' => null]],
                                        ],
                                    ],
                                ],
                            ],
                        ],
                        ['widthPct' => 50, 'blocks' => [['id' => 'sp-1', 'type' => 'spacer', 'heightMm' => 8]]],
                    ],
                ],
                [
                    'id' => 'ban-1',
                    'type' => 'banner',
                    'fill' => '#1e3a5f',
                    'runs' => [['text' => 'Seção', 'bold' => true, 'color' => '#fff', 'fontSizePt' => 12, 'fontFamily' => 'Arial', 'italic' => false, 'underline' => false, 'strike' => false, 'background' => null, 'link' => null]],
                ],
                [
                    'id' => 'abs-1',
                    'type' => 'absolute',
                    'xMm' => 10,
                    'yMm' => 20,
                    'widthMm' => 40,
                    'blocks' => [],
                ],
                [
                    'id' => 'html-1',
                    'type' => 'customHtml',
                    'html' => '<div onclick="alert(1)"><script>x</script><strong>OK</strong></div>',
                    'css' => 'color: red; behavior: url(x);',
                ],
            ],
        ],
    ]);

    expect($design['page']['headerBand']['fill'])->toBe('#1e3a5f')
        ->and($design['body']['blocks'][0]['type'])->toBe('columns')
        ->and($design['body']['blocks'][0]['columns'][0]['blocks'][0]['type'])->toBe('box')
        ->and($design['body']['blocks'][3]['html'])->toContain('strong')
        ->and($design['body']['blocks'][3]['html'])->not->toContain('script')
        ->and($design['body']['blocks'][3]['html'])->not->toContain('onclick');

    $errors = PrintLayoutDesignValidator::errors($design, PrintDocumentType::Invoice);
    expect($errors)->toBeEmpty();
});

test('patch update_block e remove_block funcionam em filhos aninhados', function () {
    $design = PrintLayoutDesignNormalizer::normalize([
        'body' => [
            'blocks' => [
                [
                    'id' => 'box-root',
                    'type' => 'box',
                    'blocks' => [
                        [
                            'id' => 'child-p',
                            'type' => 'paragraph',
                            'runs' => [['text' => 'A', 'fontFamily' => 'Arial', 'fontSizePt' => 11, 'color' => '#111', 'bold' => false, 'italic' => false, 'underline' => false, 'strike' => false, 'background' => null, 'link' => null]],
                        ],
                    ],
                ],
            ],
        ],
    ]);

    $updated = PrintLayoutDesignPatchApplier::apply($design, [
        'operations' => [
            ['action' => 'update_block', 'blockId' => 'child-p', 'changes' => ['align' => 'center']],
        ],
    ]);

    expect($updated['body']['blocks'][0]['blocks'][0]['align'])->toBe('center');

    $removed = PrintLayoutDesignPatchApplier::apply($updated, [
        'operations' => [
            ['action' => 'remove_block', 'blockId' => 'child-p'],
        ],
    ]);

    expect($removed['body']['blocks'][0]['blocks'])->toBeEmpty();
});

test('patch move_block para dentro de coluna via toParentId', function () {
    $design = PrintLayoutDesignNormalizer::normalize([
        'body' => [
            'blocks' => [
                [
                    'id' => 'loose',
                    'type' => 'paragraph',
                    'runs' => [['text' => 'X', 'fontFamily' => 'Arial', 'fontSizePt' => 11, 'color' => '#111', 'bold' => false, 'italic' => false, 'underline' => false, 'strike' => false, 'background' => null, 'link' => null]],
                ],
                [
                    'id' => 'cols',
                    'type' => 'columns',
                    'columns' => [
                        ['widthPct' => 50, 'blocks' => []],
                        ['widthPct' => 50, 'blocks' => []],
                    ],
                ],
            ],
        ],
    ]);

    $next = PrintLayoutDesignPatchApplier::apply($design, [
        'operations' => [
            [
                'action' => 'move_block',
                'blockId' => 'loose',
                'toParentId' => 'cols',
                'toColumnIndex' => 1,
                'toIndex' => 0,
            ],
        ],
    ]);

    expect($next['body']['blocks'])->toHaveCount(1)
        ->and($next['body']['blocks'][0]['columns'][1]['blocks'][0]['id'])->toBe('loose');
});

test('patch update_block substitui runs inteiro sem mesclar texto antigo', function () {
    $design = basePrintDesign();

    $next = PrintLayoutDesignPatchApplier::apply($design, [
        'operations' => [
            [
                'action' => 'update_block',
                'blockId' => 'block-title',
                'changes' => [
                    'runs' => [[
                        'text' => 'Novo título',
                        'bold' => true,
                        'italic' => false,
                        'underline' => false,
                        'strike' => false,
                        'color' => '#111827',
                        'background' => null,
                        'fontFamily' => 'Arial',
                        'fontSizePt' => 14,
                        'link' => null,
                    ]],
                ],
            ],
        ],
    ]);

    expect($next['body']['blocks'][0]['runs'])->toHaveCount(1)
        ->and($next['body']['blocks'][0]['runs'][0]['text'])->toBe('Novo título');
});

test('patch apply_theme estiliza paragrafo dentro de box', function () {
    $design = PrintLayoutDesignNormalizer::normalize([
        'body' => [
            'blocks' => [
                [
                    'id' => 'card',
                    'type' => 'box',
                    'blocks' => [
                        [
                            'id' => 'inner-title',
                            'type' => 'paragraph',
                            'align' => 'center',
                            'runs' => [[
                                'text' => 'Título interno',
                                'bold' => true,
                                'italic' => false,
                                'underline' => false,
                                'strike' => false,
                                'color' => '#111827',
                                'background' => null,
                                'fontFamily' => 'Arial',
                                'fontSizePt' => 16,
                                'link' => null,
                            ]],
                        ],
                    ],
                ],
            ],
        ],
    ]);

    $next = PrintLayoutDesignPatchApplier::apply($design, [
        'operations' => [
            [
                'action' => 'apply_theme',
                'theme' => ['primaryColor' => '#0f766e', 'fontFamily' => 'Georgia'],
            ],
        ],
    ]);

    expect($next['body']['blocks'][0]['blocks'][0]['runs'][0]['fontFamily'])->toBe('Georgia')
        ->and($next['body']['blocks'][0]['blocks'][0]['runs'][0]['color'])->toBe('#0f766e');
});

test('patch add_block suporta regiao absolutes', function () {
    $design = basePrintDesign();

    $next = PrintLayoutDesignPatchApplier::apply($design, [
        'operations' => [
            [
                'action' => 'add_block',
                'region' => 'absolutes',
                'block' => [
                    'type' => 'paragraph',
                    'runs' => [[
                        'text' => 'Absoluto',
                        'bold' => false,
                        'italic' => false,
                        'underline' => false,
                        'strike' => false,
                        'color' => '#111827',
                        'background' => null,
                        'fontFamily' => 'Arial',
                        'fontSizePt' => 11,
                        'link' => null,
                    ]],
                ],
            ],
        ],
    ]);

    expect($next['absolutes'] ?? [])->toHaveCount(1)
        ->and($next['absolutes'][0]['runs'][0]['text'])->toBe('Absoluto');
});
