<?php

use App\Enums\PrintDocumentType;
use App\Services\PrintLayouts\PrintLayoutHtmlRenderer;
use App\Support\PrintLayouts\PrintLayoutPresets;

test('renderer aplica margens da pagina no css', function () {
    $design = PrintLayoutPresets::for(PrintDocumentType::Invoice);
    $design['page']['margin'] = [
        'topMm' => 30,
        'rightMm' => 15,
        'bottomMm' => 28,
        'leftMm' => 18,
    ];

    $renderer = app(PrintLayoutHtmlRenderer::class);
    $html = $renderer->renderDocument($design, ['pagina' => '1', 'paginas' => '1']);

    expect($html)->toContain('padding: 30mm 15mm 28mm 18mm');
    expect($html)->toContain('class="print-page-flow"');
    expect($html)->toContain('margin-top: auto');
    expect($html)->toContain('print-footer--screen');
    expect($html)->not->toContain('counter(page)');
    expect($html)->not->toContain('print-footer--print-page');
});

test('renderer preserva quebras de linha em paragrafos', function () {
    $design = PrintLayoutPresets::for(PrintDocumentType::Invoice);
    $design['body']['blocks'] = [[
        'id' => 'multiline',
        'type' => 'paragraph',
        'align' => 'left',
        'runs' => [[
            'text' => "Linha 1\nLinha 2",
            'fontFamily' => 'Arial',
            'fontSizePt' => 11,
            'color' => '#111827',
            'bold' => false,
            'italic' => false,
            'underline' => false,
            'strike' => false,
            'background' => null,
            'link' => null,
        ]],
    ]];

    $renderer = app(PrintLayoutHtmlRenderer::class);
    $html = $renderer->renderDocument($design, ['pagina' => '1', 'paginas' => '1']);

    expect($html)->toContain('Linha 1<br>Linha 2');
});

test('renderer colapsa soft wrap do word em paragrafos justificados', function () {
    $design = PrintLayoutPresets::for(PrintDocumentType::Invoice);
    $design['body']['blocks'] = [[
        'id' => 'justify-paragraph',
        'type' => 'paragraph',
        'align' => 'justify',
        'indentFirstMm' => 8.9,
        'runs' => [[
            'text' => "Eu, acima identificado(a),\nDECLARO para os devidos fins.",
            'fontFamily' => 'Arial',
            'fontSizePt' => 11,
            'color' => '#222222',
            'bold' => false,
            'italic' => false,
            'underline' => false,
            'strike' => false,
            'background' => null,
            'link' => null,
        ]],
    ]];

    $renderer = app(PrintLayoutHtmlRenderer::class);
    $html = $renderer->renderDocument($design, ['pagina' => '1', 'paginas' => '1']);

    expect($html)->toContain('text-align:justify');
    expect($html)->toContain('text-justify:inter-word');
    expect($html)->toContain('Eu, acima identificado(a), DECLARO para os devidos fins.');
    expect($html)->not->toContain('Eu, acima identificado(a),<br>DECLARO');
});

test('renderer usa spans de pagina com formato configuravel', function () {
    $design = PrintLayoutPresets::for(PrintDocumentType::Invoice);
    $renderer = app(PrintLayoutHtmlRenderer::class);
    $html = $renderer->renderDocument($design, []);

    expect($html)->toContain('class="print-page-current">1</span>');
    expect($html)->toContain('class="print-page-total">1</span>');
    expect($html)->toContain('data-format="{pagina} / {paginas}"');
});

test('renderer expande tabela ligada a items', function () {
    $design = PrintLayoutPresets::for(PrintDocumentType::Quotation);
    $renderer = app(PrintLayoutHtmlRenderer::class);

    $html = $renderer->renderDocument($design, [
        'items' => [
            ['descricao' => 'Item A', 'quantidade' => 2, 'total' => 100],
            ['descricao' => 'Item B', 'quantidade' => 1, 'total' => 50],
        ],
        'pagina' => '1',
        'paginas' => '1',
    ]);

    expect($html)->toContain('Item A');
    expect($html)->toContain('Item B');
    expect($html)->toContain('<table');
});

test('renderer respeita titulo e campo extras de coluna na tabela de itens', function () {
    $design = PrintLayoutPresets::for(PrintDocumentType::Quotation);
    $design['body']['blocks'] = [[
        'id' => 'items-table',
        'type' => 'table',
        'dataSource' => 'items',
        'showHeader' => true,
        'zebra' => false,
        'borders' => true,
        'columns' => [
            ['id' => 'c1', 'label' => 'Produto', 'field' => 'descricao', 'widthPct' => 40, 'align' => 'left', 'format' => 'text', 'visible' => true],
            ['id' => 'c2', 'label' => 'Código SKU', 'field' => 'codigo', 'widthPct' => 20, 'align' => 'left', 'format' => 'text', 'visible' => true],
            ['id' => 'c3', 'label' => 'Qtd.', 'field' => 'quantidade', 'widthPct' => 15, 'align' => 'right', 'format' => 'qty', 'visible' => true],
            ['id' => 'c4', 'label' => 'Total R$', 'field' => 'total', 'widthPct' => 25, 'align' => 'right', 'format' => 'money', 'visible' => true],
        ],
        'rows' => [],
    ]];

    $renderer = app(PrintLayoutHtmlRenderer::class);
    $html = $renderer->renderDocument($design, [
        'items' => [
            ['codigo' => 'SKU-9', 'descricao' => 'Andaime', 'quantidade' => 3, 'total' => 900],
        ],
        'pagina' => '1',
        'paginas' => '1',
    ]);

    expect($html)->toContain('Produto')
        ->and($html)->toContain('Código SKU')
        ->and($html)->toContain('Total R$')
        ->and($html)->toContain('SKU-9')
        ->and($html)->toContain('Andaime');
});

test('renderer preserva formatacao em celulas estaticas coladas do word', function () {
    $design = PrintLayoutPresets::for(PrintDocumentType::Invoice);
    $design['body']['blocks'] = [[
        'id' => 'static-table',
        'type' => 'table',
        'dataSource' => null,
        'showHeader' => true,
        'zebra' => false,
        'borders' => true,
        'columns' => [
            ['id' => 'c1', 'label' => 'Descrição', 'field' => 'col_1', 'widthPct' => 70, 'align' => 'left', 'format' => 'text', 'visible' => true],
            ['id' => 'c2', 'label' => 'Valor', 'field' => 'col_2', 'widthPct' => 30, 'align' => 'right', 'format' => 'text', 'visible' => true],
        ],
        'rows' => [[
            'col_1' => ['runs' => [[
                'text' => 'Serviço de locação',
                'fontFamily' => 'Arial',
                'fontSizePt' => 11,
                'color' => '#111827',
                'bold' => false,
                'italic' => false,
                'underline' => false,
                'strike' => false,
                'background' => null,
                'link' => null,
            ]]],
            'col_2' => ['runs' => [[
                'text' => 'R$ 1.000,00',
                'fontFamily' => 'Arial',
                'fontSizePt' => 11,
                'color' => '#111827',
                'bold' => true,
                'italic' => false,
                'underline' => false,
                'strike' => false,
                'background' => null,
                'link' => null,
            ]]],
        ]],
        'totals' => ['enabled' => false, 'fields' => []],
    ]];

    $renderer = app(PrintLayoutHtmlRenderer::class);
    $html = $renderer->renderDocument($design, ['pagina' => '1', 'paginas' => '1']);

    expect($html)->toContain('Serviço de locação');
    expect($html)->toContain('R$ 1.000,00');
    expect($html)->toContain('font-weight:700');
    expect($html)->toContain('text-align:right');
});

test('renderer aplica padding customizado em celulas estaticas', function () {
    $design = PrintLayoutPresets::for(PrintDocumentType::Invoice);
    $design['body']['blocks'] = [[
        'id' => 'static-table-padding',
        'type' => 'table',
        'dataSource' => null,
        'showHeader' => false,
        'zebra' => false,
        'borders' => true,
        'columns' => [
            ['id' => 'c1', 'label' => 'Campo', 'field' => 'col_1', 'widthPct' => 50, 'align' => 'left', 'format' => 'text', 'visible' => true],
            ['id' => 'c2', 'label' => 'Valor', 'field' => 'col_2', 'widthPct' => 50, 'align' => 'left', 'format' => 'text', 'visible' => true],
        ],
        'rows' => [[
            'col_1' => [
                'runs' => [['text' => 'Nome', 'fontFamily' => 'Arial', 'fontSizePt' => 11, 'color' => '#111827', 'bold' => false, 'italic' => false, 'underline' => false, 'strike' => false, 'background' => null, 'link' => null]],
                'paddingMm' => ['topMm' => 0.13, 'rightMm' => 0.21, 'bottomMm' => 0.13, 'leftMm' => 0.21],
            ],
            'col_2' => [
                'runs' => [['text' => 'João', 'fontFamily' => 'Arial', 'fontSizePt' => 11, 'color' => '#111827', 'bold' => false, 'italic' => false, 'underline' => false, 'strike' => false, 'background' => null, 'link' => null]],
            ],
        ]],
        'totals' => ['enabled' => false, 'fields' => []],
    ]];

    $renderer = app(PrintLayoutHtmlRenderer::class);
    $html = $renderer->renderDocument($design, ['pagina' => '1', 'paginas' => '1']);

    expect($html)->toContain('padding:0.13mm 0.21mm 0.13mm 0.21mm');
    expect($html)->toContain('padding:1.5mm 2mm 1.5mm 2mm');
});

test('renderer aplica margem externa da tabela estatica', function () {
    $design = PrintLayoutPresets::for(PrintDocumentType::Invoice);
    $design['body']['blocks'] = [[
        'id' => 'static-table-margin',
        'type' => 'table',
        'dataSource' => null,
        'showHeader' => false,
        'zebra' => false,
        'borders' => true,
        'align' => 'center',
        'widthPct' => 80,
        'spaceBeforePt' => 12,
        'spaceAfterPt' => 16,
        'indentLeftMm' => 5,
        'indentRightMm' => 3,
        'columns' => [
            ['id' => 'c1', 'label' => 'A', 'field' => 'col_1', 'widthPct' => 50, 'align' => 'left', 'format' => 'text', 'visible' => true],
            ['id' => 'c2', 'label' => 'B', 'field' => 'col_2', 'widthPct' => 50, 'align' => 'left', 'format' => 'text', 'visible' => true],
        ],
        'rows' => [[
            'col_1' => ['runs' => [['text' => 'Esquerda', 'fontFamily' => 'Arial', 'fontSizePt' => 11, 'color' => '#111827', 'bold' => false, 'italic' => false, 'underline' => false, 'strike' => false, 'background' => null, 'link' => null]]],
            'col_2' => ['runs' => [['text' => 'Direita', 'fontFamily' => 'Arial', 'fontSizePt' => 11, 'color' => '#111827', 'bold' => false, 'italic' => false, 'underline' => false, 'strike' => false, 'background' => null, 'link' => null]]],
        ]],
        'totals' => ['enabled' => false, 'fields' => []],
    ]];

    $renderer = app(PrintLayoutHtmlRenderer::class);
    $html = $renderer->renderDocument($design, ['pagina' => '1', 'paginas' => '1']);

    expect($html)->toContain('padding-top:12pt;padding-bottom:16pt;padding-left:5mm;padding-right:3mm');
    expect($html)->not->toContain('margin:8pt 0');
});

test('renderer aplica larguras percentuais das colunas com table-layout fixed', function () {
    $design = PrintLayoutPresets::for(PrintDocumentType::Invoice);
    $design['body']['blocks'] = [[
        'id' => 'widths-table',
        'type' => 'table',
        'dataSource' => null,
        'showHeader' => true,
        'zebra' => false,
        'borders' => true,
        'widthPct' => 100,
        'columns' => [
            ['id' => 'c1', 'label' => 'Estreita', 'field' => 'col_1', 'widthPct' => 20, 'align' => 'left', 'format' => 'text', 'visible' => true],
            ['id' => 'c2', 'label' => 'Larga', 'field' => 'col_2', 'widthPct' => 80, 'align' => 'left', 'format' => 'text', 'visible' => true],
        ],
        'rows' => [[
            'col_1' => ['runs' => [['text' => 'A', 'fontFamily' => 'Arial', 'fontSizePt' => 11, 'color' => '#111827', 'bold' => false, 'italic' => false, 'underline' => false, 'strike' => false, 'background' => null, 'link' => null]]],
            'col_2' => ['runs' => [['text' => 'Texto bem longo que nao deve forcar a coluna estreita', 'fontFamily' => 'Arial', 'fontSizePt' => 11, 'color' => '#111827', 'bold' => false, 'italic' => false, 'underline' => false, 'strike' => false, 'background' => null, 'link' => null]]],
        ]],
        'totals' => ['enabled' => false, 'fields' => []],
    ]];

    $renderer = app(PrintLayoutHtmlRenderer::class);
    $html = $renderer->renderDocument($design, []);

    expect($html)->toContain('table-layout:fixed');
    expect($html)->toContain('<col style="width:20%;">');
    expect($html)->toContain('<col style="width:80%;">');
    expect($html)->toContain('width:20%;padding:');
    expect($html)->toContain('width:80%;padding:');
});

test('renderer aplica alinhamento vertical nas celulas da tabela', function () {
    $design = PrintLayoutPresets::for(PrintDocumentType::Invoice);
    $design['body']['blocks'] = [[
        'id' => 'valign-table',
        'type' => 'table',
        'dataSource' => null,
        'showHeader' => true,
        'zebra' => false,
        'borders' => true,
        'columns' => [
            ['id' => 'c1', 'label' => 'Topo', 'field' => 'col_1', 'widthPct' => 50, 'align' => 'left', 'verticalAlign' => 'top', 'format' => 'text', 'visible' => true],
            ['id' => 'c2', 'label' => 'Base', 'field' => 'col_2', 'widthPct' => 50, 'align' => 'left', 'verticalAlign' => 'bottom', 'format' => 'text', 'visible' => true],
        ],
        'rows' => [[
            'col_1' => [
                'runs' => [['text' => 'A', 'fontFamily' => 'Arial', 'fontSizePt' => 11, 'color' => '#111827', 'bold' => false, 'italic' => false, 'underline' => false, 'strike' => false, 'background' => null, 'link' => null]],
                'verticalAlign' => 'middle',
            ],
            'col_2' => [
                'runs' => [['text' => 'B', 'fontFamily' => 'Arial', 'fontSizePt' => 11, 'color' => '#111827', 'bold' => false, 'italic' => false, 'underline' => false, 'strike' => false, 'background' => null, 'link' => null]],
            ],
        ]],
        'totals' => ['enabled' => false, 'fields' => []],
    ]];

    $renderer = app(PrintLayoutHtmlRenderer::class);
    $html = $renderer->renderDocument($design, []);

    expect($html)->toContain('vertical-align:top');
    expect($html)->toContain('vertical-align:middle');
    expect($html)->toContain('vertical-align:bottom');
});

test('renderer aplica bordas configuraveis na tabela', function () {
    $design = PrintLayoutPresets::for(PrintDocumentType::Invoice);
    $design['body']['blocks'] = [[
        'id' => 'border-table',
        'type' => 'table',
        'dataSource' => null,
        'showHeader' => false,
        'zebra' => false,
        'borders' => true,
        'border' => [
            'enabled' => true,
            'color' => '#17365d',
            'widthPt' => 1.5,
            'outer' => true,
            'horizontal' => true,
            'vertical' => false,
        ],
        'columns' => [
            ['id' => 'c1', 'label' => 'A', 'field' => 'col_1', 'widthPct' => 50, 'align' => 'left', 'format' => 'text', 'visible' => true],
            ['id' => 'c2', 'label' => 'B', 'field' => 'col_2', 'widthPct' => 50, 'align' => 'left', 'format' => 'text', 'visible' => true],
        ],
        'rows' => [
            [
                'col_1' => ['runs' => [['text' => 'Linha 1', 'fontFamily' => 'Arial', 'fontSizePt' => 11, 'color' => '#111827', 'bold' => false, 'italic' => false, 'underline' => false, 'strike' => false, 'background' => null, 'link' => null]]],
                'col_2' => ['runs' => [['text' => 'Valor 1', 'fontFamily' => 'Arial', 'fontSizePt' => 11, 'color' => '#111827', 'bold' => false, 'italic' => false, 'underline' => false, 'strike' => false, 'background' => null, 'link' => null]]],
            ],
            [
                'col_1' => ['runs' => [['text' => 'Linha 2', 'fontFamily' => 'Arial', 'fontSizePt' => 11, 'color' => '#111827', 'bold' => false, 'italic' => false, 'underline' => false, 'strike' => false, 'background' => null, 'link' => null]]],
                'col_2' => ['runs' => [['text' => 'Valor 2', 'fontFamily' => 'Arial', 'fontSizePt' => 11, 'color' => '#111827', 'bold' => false, 'italic' => false, 'underline' => false, 'strike' => false, 'background' => null, 'link' => null]]],
            ],
        ],
        'totals' => ['enabled' => false, 'fields' => []],
    ]];

    $renderer = app(PrintLayoutHtmlRenderer::class);
    $html = $renderer->renderDocument($design, ['pagina' => '1', 'paginas' => '1']);

    expect($html)->toContain('1.5pt solid #17365d');
    expect($html)->toContain('border-top:1.5pt solid #17365d');
    expect($html)->toContain('border-left:none');
});

test('renderer usa cabeçalho da primeira página quando differentFirstPage', function () {
    $design = PrintLayoutPresets::for(PrintDocumentType::Invoice);
    $design['page']['differentFirstPage'] = true;
    $design['header']['first']['blocks'] = [[
        'id' => 'first-header',
        'type' => 'paragraph',
        'align' => 'left',
        'runs' => [[
            'text' => 'PRIMEIRA PAGINA',
            'fontFamily' => 'Arial',
            'fontSizePt' => 12,
            'color' => '#111827',
            'bold' => true,
            'italic' => false,
            'underline' => false,
            'strike' => false,
            'background' => null,
            'link' => null,
        ]],
    ]];

    $renderer = app(PrintLayoutHtmlRenderer::class);
    $html = $renderer->renderDocument($design, ['pagina' => '1', 'paginas' => '2']);

    expect($html)->toContain('PRIMEIRA PAGINA');
});

test('renderer omite bloco com visibleWhen empty', function () {
    $design = PrintLayoutPresets::for(PrintDocumentType::Fiscal);
    $design['body']['blocks'][] = [
        'id' => 'conditional',
        'type' => 'paragraph',
        'align' => 'left',
        'visibleWhen' => ['field' => 'fiscal.protocolo', 'op' => 'filled'],
        'runs' => [[
            'text' => 'PROTOCOLO VISIVEL',
            'fontFamily' => 'Arial',
            'fontSizePt' => 11,
            'color' => '#111827',
            'bold' => false,
            'italic' => false,
            'underline' => false,
            'strike' => false,
            'background' => null,
            'link' => null,
        ]],
    ];

    $renderer = app(PrintLayoutHtmlRenderer::class);

    $hidden = $renderer->renderDocument($design, [
        'fiscal' => ['protocolo' => ''],
        'pagina' => '1',
        'paginas' => '1',
    ]);
    $visible = $renderer->renderDocument($design, [
        'fiscal' => ['protocolo' => 'PROT-999'],
        'pagina' => '1',
        'paginas' => '1',
    ]);

    expect($hidden)->not->toContain('PROTOCOLO VISIVEL');
    expect($visible)->toContain('PROTOCOLO VISIVEL');
});

test('html renderer renderiza box columns e bands profissionais', function () {
    $design = PrintLayoutPresets::enterpriseInvoice();
    $renderer = app(PrintLayoutHtmlRenderer::class);
    $html = $renderer->renderDocument($design, [
        'empresa' => ['nome' => 'Gestão Hub Demo', 'documento' => '00.000.000/0001-00', 'logo' => ''],
        'parceiro' => ['nome' => 'Cliente SA'],
        'titulo' => ['numero' => 'FAT-1', 'vencimento' => '30/08/2026'],
        'totais' => ['total' => 'R$ 100,00'],
        'items' => [],
        'pagina' => '1',
        'paginas' => '1',
    ]);

    expect($html)->toContain('pl-box')
        ->and($html)->toContain('pl-columns')
        ->and($html)->toContain('pl-header-band')
        ->and($html)->toContain('FATURA');
});

test('html columns descontam gapMm para não estourar margem', function () {
    $design = [
        'version' => 1,
        'page' => [
            'widthMm' => 210,
            'heightMm' => 297,
            'orientation' => 'portrait',
            'margin' => ['topMm' => 10, 'rightMm' => 10, 'bottomMm' => 10, 'leftMm' => 10],
            'headerDistanceMm' => 0,
            'footerDistanceMm' => 0,
            'background' => '#ffffff',
        ],
        'header' => ['default' => ['blocks' => []]],
        'footer' => ['default' => ['blocks' => []]],
        'body' => [
            'blocks' => [[
                'id' => 'cols-1',
                'type' => 'columns',
                'gapMm' => 4,
                'verticalAlign' => 'top',
                'columns' => [
                    [
                        'widthPct' => 50,
                        'blocks' => [[
                            'id' => 'p1',
                            'type' => 'paragraph',
                            'runs' => [['text' => 'Esquerda']],
                        ]],
                    ],
                    [
                        'widthPct' => 50,
                        'blocks' => [[
                            'id' => 'p2',
                            'type' => 'paragraph',
                            'runs' => [['text' => 'Direita']],
                        ]],
                    ],
                ],
            ]],
        ],
        'absolutes' => [],
    ];

    $html = app(PrintLayoutHtmlRenderer::class)->renderDocument($design, [
        'pagina' => '1',
        'paginas' => '1',
    ]);

    expect($html)->toContain('calc((100% - 4mm) * 0.5)')
        ->and($html)->not->toContain('flex:0 0 50%;max-width:50%');
});

test('html zera margens padrao de paragrafos e listas para espelhar pdf', function () {
    $design = PrintLayoutPresets::for(PrintDocumentType::Contract);
    $html = app(PrintLayoutHtmlRenderer::class)->renderDocument($design, [
        'pagina' => '1',
        'paginas' => '1',
    ]);

    expect($html)->toContain('margin:0;text-align:')
        ->and($html)->toContain('.print-doc p, .print-preview-stack p { margin: 0; }')
        ->and($html)->toContain('.print-doc ul, .print-doc ol, .print-preview-stack ul, .print-preview-stack ol { margin: 0; padding: 0; }')
        ->and($html)->toContain('.print-doc li, .print-preview-stack li { margin: 0; }')
        ->and($html)->toContain('.print-doc th, .print-doc td, .print-preview-stack th, .print-preview-stack td { margin: 0; }');
});

test('html lista espelha recuo e line-height do pdf', function () {
    $design = PrintLayoutPresets::for(PrintDocumentType::Quotation);
    $design['body']['blocks'] = [[
        'id' => 'list',
        'type' => 'list',
        'listKind' => 'ul',
        'items' => [[
            'level' => 1,
            'runs' => [['text' => 'Item aninhado', 'fontFamily' => 'Arial', 'fontSizePt' => 11, 'color' => '#111827', 'bold' => false, 'italic' => false, 'underline' => false, 'strike' => false, 'background' => null, 'link' => null]],
        ]],
    ]];

    $html = app(PrintLayoutHtmlRenderer::class)->renderDocument($design, [
        'pagina' => '1',
        'paginas' => '1',
    ]);

    expect($html)->toContain('line-height:5mm')
        ->and($html)->toContain('padding-left:14mm')
        ->and($html)->toContain('list-style:none');
});

test('html tabela usa altura fixa de linha alinhada ao pdf', function () {
    $design = PrintLayoutPresets::for(PrintDocumentType::Quotation);
    $design['body']['blocks'] = [[
        'id' => 'items-table',
        'type' => 'table',
        'dataSource' => 'items',
        'showHeader' => true,
        'columns' => [
            ['id' => 'c1', 'label' => 'Desc', 'field' => 'descricao', 'widthPct' => 100, 'align' => 'left', 'format' => 'text', 'visible' => true],
        ],
        'rows' => [],
    ]];

    $html = app(PrintLayoutHtmlRenderer::class)->renderDocument($design, [
        'items' => [['descricao' => 'Furadeira', 'quantidade' => 1, 'total' => 100]],
        'pagina' => '1',
        'paginas' => '1',
    ]);

    expect($html)->toMatch('/min-height:\d+\.?\d*mm/')
        ->and($html)->toContain('font-size:10pt');
});

test('html imagem reserva altura proporcional ao pdf', function () {
    $design = PrintLayoutPresets::for(PrintDocumentType::Quotation);
    $design['body']['blocks'] = [[
        'id' => 'logo',
        'type' => 'image',
        'src' => 'https://example.com/logo.png',
        'widthMm' => 40,
        'align' => 'left',
    ]];

    $html = app(PrintLayoutHtmlRenderer::class)->renderDocument($design, [
        'pagina' => '1',
        'paginas' => '1',
    ]);

    expect($html)->toContain('width:40mm')
        ->and($html)->toContain('height:16.8mm')
        ->and($html)->toContain('object-fit:contain');
});

test('html qr code renderiza imagem com tamanho fixo', function () {
    $design = PrintLayoutPresets::for(PrintDocumentType::Quotation);
    $design['body']['blocks'] = [[
        'id' => 'qr',
        'type' => 'qr',
        'content' => 'https://gestaohub.test/doc/1',
        'align' => 'center',
    ]];

    $html = app(PrintLayoutHtmlRenderer::class)->renderDocument($design, [
        'pagina' => '1',
        'paginas' => '1',
    ]);

    expect($html)->toContain('width:28mm')
        ->and($html)->toContain('height:28mm')
        ->and($html)->toContain('data:image/png;base64,');
});
