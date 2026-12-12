<?php

use App\Enums\PrintDocumentType;
use App\Services\PrintLayouts\PrintLayoutPdfRenderer;
use App\Support\PrintLayouts\PrintLayoutPresets;

function countPdfContentPages(string $binary): int
{
    return preg_match_all('/\/Type \/Page[^s]/', $binary) ?: 0;
}

test('pdf banner com radius gera path arredondado', function () {
    $design = PrintLayoutPresets::for(PrintDocumentType::Quotation);
    $design['body']['blocks'] = [[
        'id' => 'banner-round',
        'type' => 'banner',
        'fill' => '#0f172a',
        'radiusMm' => 1,
        'paddingMm' => ['topMm' => 3, 'rightMm' => 4, 'bottomMm' => 3, 'leftMm' => 4],
        'align' => 'left',
        'runs' => [[
            'text' => 'Cliente',
            'fontFamily' => 'Arial',
            'fontSizePt' => 12,
            'color' => '#ffffff',
            'bold' => true,
            'italic' => false,
            'underline' => false,
            'strike' => false,
            'background' => null,
            'link' => null,
        ]],
    ]];

    $binary = app(PrintLayoutPdfRenderer::class)->buildFromDesign($design, [
        'pagina' => '1',
        'paginas' => '1',
    ]);

    expect($binary)->toStartWith('%PDF');

    // Conteúdo Flate — inflar streams e contar curvas Bezier do RoundedRect.
    $curveOps = 0;
    if (preg_match_all('/stream\r?\n(.*?)\r?\nendstream/s', $binary, $matches) > 0) {
        foreach ($matches[1] as $raw) {
            $inflated = @gzuncompress($raw) ?: @gzinflate($raw) ?: $raw;
            $curveOps += substr_count((string) $inflated, ' c');
        }
    }

    expect($curveOps)->toBeGreaterThan(3);
});

test('pdf box com accent bar respeita radius via clip', function () {
    $design = PrintLayoutPresets::for(PrintDocumentType::Quotation);
    $design['body']['blocks'] = [[
        'id' => 'client-box',
        'type' => 'box',
        'fill' => '#f8fafc',
        'radiusMm' => 2,
        'border' => ['enabled' => true, 'color' => '#e2e8f0', 'widthPt' => 0.75, 'sides' => 'TBLR'],
        'accentBar' => ['side' => 'left', 'widthMm' => 1.5, 'color' => '#0f172a'],
        'paddingMm' => ['topMm' => 3.5, 'rightMm' => 4, 'bottomMm' => 3.5, 'leftMm' => 4],
        'blocks' => [[
            'id' => 'name',
            'type' => 'paragraph',
            'align' => 'left',
            'runs' => [[
                'text' => 'Cliente Exemplo',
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
        ]],
    ]];

    $binary = app(PrintLayoutPdfRenderer::class)->buildFromDesign($design, []);

    expect($binary)->toStartWith('%PDF');

    $hasClip = false;
    if (preg_match_all('/stream\r?\n(.*?)\r?\nendstream/s', $binary, $matches) > 0) {
        foreach ($matches[1] as $raw) {
            $inflated = @gzuncompress($raw) ?: @gzinflate($raw) ?: $raw;
            if (str_contains((string) $inflated, 'W n')) {
                $hasClip = true;
                break;
            }
        }
    }

    expect($hasClip)->toBeTrue();
});

test('pdf columns repetidas nao geram paginas espurias por auto page break', function () {
    $design = PrintLayoutPresets::for(PrintDocumentType::Quotation);
    $columnsBlock = [
        'id' => 'obs-total',
        'type' => 'columns',
        'gapMm' => 4,
        'columns' => [
            [
                'widthPct' => 50,
                'blocks' => [[
                    'id' => 'obs-box',
                    'type' => 'box',
                    'fill' => '#ffffff',
                    'radiusMm' => 2,
                    'border' => ['enabled' => true, 'color' => '#e2e8f0', 'widthPt' => 0.75, 'sides' => 'TBLR'],
                    'paddingMm' => ['topMm' => 3, 'rightMm' => 4, 'bottomMm' => 3, 'leftMm' => 4],
                    'blocks' => [[
                        'id' => 'obs-title',
                        'type' => 'paragraph',
                        'runs' => [['text' => 'Observações', 'fontFamily' => 'Arial', 'fontSizePt' => 11, 'color' => '#111827', 'bold' => true, 'italic' => false, 'underline' => false, 'strike' => false, 'background' => null, 'link' => null]],
                    ], [
                        'id' => 'obs-text',
                        'type' => 'paragraph',
                        'runs' => [['text' => 'Observações de exemplo para pré-visualização.', 'fontFamily' => 'Arial', 'fontSizePt' => 10, 'color' => '#111827', 'bold' => false, 'italic' => false, 'underline' => false, 'strike' => false, 'background' => null, 'link' => null]],
                    ]],
                ]],
            ],
            [
                'widthPct' => 50,
                'blocks' => [[
                    'id' => 'total-box',
                    'type' => 'box',
                    'fill' => '#f8fafc',
                    'radiusMm' => 2,
                    'paddingMm' => ['topMm' => 3, 'rightMm' => 4, 'bottomMm' => 3, 'leftMm' => 4],
                    'blocks' => [[
                        'id' => 'total-line',
                        'type' => 'paragraph',
                        'align' => 'right',
                        'runs' => [['text' => 'Total R$ 1.550,00', 'fontFamily' => 'Arial', 'fontSizePt' => 11, 'color' => '#111827', 'bold' => true, 'italic' => false, 'underline' => false, 'strike' => false, 'background' => null, 'link' => null]],
                    ]],
                ]],
            ],
        ],
    ];

    $design['body']['blocks'] = array_merge($design['body']['blocks'], array_fill(0, 8, $columnsBlock));

    $binary = app(PrintLayoutPdfRenderer::class)->buildFromDesign($design, [
        'documento' => ['numero' => 'ORC-1'],
        'items' => [
            ['descricao' => 'Item A', 'quantidade' => 2, 'total' => 100],
        ],
        'parceiro' => ['nome' => 'Cliente SA'],
    ]);

    expect($binary)->toStartWith('%PDF');
    expect(substr_count($binary, '/Type /Page'))->toBeLessThanOrEqual(4);
});

test('pagination plan alinha total de paginas com pdf para columns repetidas', function () {
    $design = PrintLayoutPresets::for(PrintDocumentType::Quotation);
    $columnsBlock = [
        'id' => 'obs-total',
        'type' => 'columns',
        'gapMm' => 4,
        'columns' => [
            [
                'widthPct' => 50,
                'blocks' => [[
                    'id' => 'obs-box',
                    'type' => 'box',
                    'fill' => '#ffffff',
                    'radiusMm' => 2,
                    'border' => ['enabled' => true, 'color' => '#e2e8f0', 'widthPt' => 0.75, 'sides' => 'TBLR'],
                    'paddingMm' => ['topMm' => 3, 'rightMm' => 4, 'bottomMm' => 3, 'leftMm' => 4],
                    'blocks' => [[
                        'id' => 'obs-title',
                        'type' => 'paragraph',
                        'runs' => [['text' => 'Observações', 'fontFamily' => 'Arial', 'fontSizePt' => 11, 'color' => '#111827', 'bold' => true, 'italic' => false, 'underline' => false, 'strike' => false, 'background' => null, 'link' => null]],
                    ]],
                ]],
            ],
            [
                'widthPct' => 50,
                'blocks' => [[
                    'id' => 'total-box',
                    'type' => 'box',
                    'fill' => '#f8fafc',
                    'radiusMm' => 2,
                    'paddingMm' => ['topMm' => 3, 'rightMm' => 4, 'bottomMm' => 3, 'leftMm' => 4],
                    'blocks' => [[
                        'id' => 'total-line',
                        'type' => 'paragraph',
                        'align' => 'right',
                        'runs' => [['text' => 'Total R$ 1.550,00', 'fontFamily' => 'Arial', 'fontSizePt' => 11, 'color' => '#111827', 'bold' => true, 'italic' => false, 'underline' => false, 'strike' => false, 'background' => null, 'link' => null]],
                    ]],
                ]],
            ],
        ],
    ];

    $design['body']['blocks'] = array_merge($design['body']['blocks'], array_fill(0, 8, $columnsBlock));
    $data = [
        'documento' => ['numero' => 'ORC-1'],
        'items' => [
            ['descricao' => 'Item A', 'quantidade' => 2, 'total' => 100],
        ],
        'parceiro' => ['nome' => 'Cliente SA'],
    ];

    $renderer = app(PrintLayoutPdfRenderer::class);
    $plan = $renderer->paginationPlan($design, $data);
    $binary = $renderer->buildFromDesign($design, $data);
    $pdfPages = countPdfContentPages($binary);

    expect($plan['totalPages'])->toBe($pdfPages);
    expect($plan['pages'][0]['breakBeforeBlockIndex'])->toBe(0);
    expect($plan['pages'][1]['breakBeforeBlockIndex'] ?? null)->toBeGreaterThan(0);
});

test('pdf sem repeatHeader nao redesenha blocos do cabecalho nas paginas seguintes', function () {
    $design = PrintLayoutPresets::for(PrintDocumentType::Quotation);
    $design['page']['repeatHeader'] = false;
    $design['page']['margin'] = [
        'topMm' => 10,
        'rightMm' => 10,
        'bottomMm' => 10,
        'leftMm' => 10,
    ];
    $design['header']['default']['blocks'] = [[
        'id' => 'hdr-marker',
        'type' => 'paragraph',
        'align' => 'left',
        'runs' => [[
            'text' => 'CABECALHO_UNICO_XYZ',
            'fontFamily' => 'Arial',
            'fontSizePt' => 11,
            'color' => '#111827',
            'bold' => true,
            'italic' => false,
            'underline' => false,
            'strike' => false,
            'background' => null,
            'link' => null,
        ]],
    ]];
    $design['body']['blocks'] = [
        [
            'id' => 'p1',
            'type' => 'paragraph',
            'runs' => [['text' => 'Pagina um', 'fontFamily' => 'Arial', 'fontSizePt' => 11, 'color' => '#111827', 'bold' => false, 'italic' => false, 'underline' => false, 'strike' => false, 'background' => null, 'link' => null]],
        ],
        ['id' => 'pb', 'type' => 'page_break'],
        [
            'id' => 'p2',
            'type' => 'paragraph',
            'runs' => [['text' => 'Pagina dois', 'fontFamily' => 'Arial', 'fontSizePt' => 11, 'color' => '#111827', 'bold' => false, 'italic' => false, 'underline' => false, 'strike' => false, 'background' => null, 'link' => null]],
        ],
    ];

    $binary = app(PrintLayoutPdfRenderer::class)->buildFromDesign($design, []);
    $plain = '';
    if (preg_match_all('/stream\r?\n(.*?)\r?\nendstream/s', $binary, $matches) > 0) {
        foreach ($matches[1] as $raw) {
            $inflated = @gzuncompress($raw) ?: @gzinflate($raw) ?: $raw;
            $plain .= (string) $inflated;
        }
    }

    expect($binary)->toStartWith('%PDF');
    expect(substr_count($binary, '/Type /Page'))->toBeGreaterThanOrEqual(2);
    // Texto do cabeçalho só uma vez no conteúdo (página 1).
    expect(substr_count($plain, 'CABECALHO_UNICO_XYZ'))->toBe(1);
});

test('pdf com repeatHeader redesenha cabecalho em cada pagina', function () {
    $design = PrintLayoutPresets::for(PrintDocumentType::Quotation);
    $design['page']['repeatHeader'] = true;
    $design['header']['default']['blocks'] = [[
        'id' => 'hdr-marker',
        'type' => 'paragraph',
        'align' => 'left',
        'runs' => [[
            'text' => 'CABECALHO_REPETIDO_XYZ',
            'fontFamily' => 'Arial',
            'fontSizePt' => 11,
            'color' => '#111827',
            'bold' => true,
            'italic' => false,
            'underline' => false,
            'strike' => false,
            'background' => null,
            'link' => null,
        ]],
    ]];
    $design['body']['blocks'] = [
        ['id' => 'p1', 'type' => 'paragraph', 'runs' => [['text' => 'Um', 'fontFamily' => 'Arial', 'fontSizePt' => 11, 'color' => '#111827', 'bold' => false, 'italic' => false, 'underline' => false, 'strike' => false, 'background' => null, 'link' => null]]],
        ['id' => 'pb', 'type' => 'page_break'],
        ['id' => 'p2', 'type' => 'paragraph', 'runs' => [['text' => 'Dois', 'fontFamily' => 'Arial', 'fontSizePt' => 11, 'color' => '#111827', 'bold' => false, 'italic' => false, 'underline' => false, 'strike' => false, 'background' => null, 'link' => null]]],
    ];

    $binary = app(PrintLayoutPdfRenderer::class)->buildFromDesign($design, []);
    $plain = '';
    if (preg_match_all('/stream\r?\n(.*?)\r?\nendstream/s', $binary, $matches) > 0) {
        foreach ($matches[1] as $raw) {
            $inflated = @gzuncompress($raw) ?: @gzinflate($raw) ?: $raw;
            $plain .= (string) $inflated;
        }
    }

    expect(substr_count($plain, 'CABECALHO_REPETIDO_XYZ'))->toBeGreaterThanOrEqual(2);
});

test('pdf renderer gera documento pdf valido a partir do design', function () {
    $design = PrintLayoutPresets::for(PrintDocumentType::Quotation);
    $design['body']['blocks'][] = [
        'id' => 'page-break-test',
        'type' => 'page_break',
    ];
    $design['body']['blocks'][] = [
        'id' => 'accent-paragraph',
        'type' => 'paragraph',
        'align' => 'left',
        'runs' => [[
            'text' => 'Cliente em São Paulo — R$ 1.234,56',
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

    $binary = app(PrintLayoutPdfRenderer::class)->buildFromDesign($design, [
        'documento' => ['numero' => 'ORC-1', 'titulo' => 'Orçamento'],
        'items' => [
            ['descricao' => 'Item A', 'quantidade' => 2, 'total' => 100],
            ['descricao' => 'Item B', 'quantidade' => 1, 'total' => 50],
        ],
        'empresa' => ['nome' => 'Gestão Hub Demo', 'logo' => ''],
        'parceiro' => ['nome' => 'Cliente São Paulo'],
    ]);

    expect($binary)->toStartWith('%PDF');
    expect(strlen($binary))->toBeGreaterThan(500);
});

test('pdf renderer aplica fundo e borda da tabela do studio', function () {
    $design = PrintLayoutPresets::for(PrintDocumentType::Invoice);
    $design['body']['blocks'] = [[
        'id' => 'styled-table',
        'type' => 'table',
        'dataSource' => null,
        'showHeader' => true,
        'zebra' => true,
        'borders' => true,
        'border' => [
            'enabled' => true,
            'color' => '#ff0000',
            'widthPt' => 2.5,
            'outer' => true,
            'horizontal' => true,
            'vertical' => false,
        ],
        'columns' => [
            [
                'id' => 'c1',
                'label' => 'Col A',
                'field' => 'a',
                'widthPct' => 50,
                'align' => 'left',
                'visible' => true,
                'headerBackground' => '#112233',
            ],
            [
                'id' => 'c2',
                'label' => 'Col B',
                'field' => 'b',
                'widthPct' => 50,
                'align' => 'right',
                'visible' => true,
                'headerBackground' => '#112233',
            ],
        ],
        'rows' => [
            [
                'a' => ['runs' => [['text' => 'Um']], 'background' => '#abcdef'],
                'b' => ['runs' => [['text' => 'Dois']], 'background' => null],
            ],
            [
                'a' => ['runs' => [['text' => 'Tres']], 'background' => null],
                'b' => ['runs' => [['text' => 'Quatro']], 'background' => null],
            ],
        ],
    ]];

    $binary = app(PrintLayoutPdfRenderer::class)->buildFromDesign($design, []);

    expect($binary)->toStartWith('%PDF');
    expect(strlen($binary))->toBeGreaterThan(400);
});

test('pdf renderer respeita page break gerando multiplas paginas', function () {
    $design = PrintLayoutPresets::for(PrintDocumentType::Invoice);
    $design['body']['blocks'] = [
        [
            'id' => 'p1',
            'type' => 'paragraph',
            'align' => 'left',
            'runs' => [['text' => 'Pagina um', 'fontFamily' => 'Arial', 'fontSizePt' => 11, 'color' => '#111827', 'bold' => false, 'italic' => false, 'underline' => false, 'strike' => false, 'background' => null, 'link' => null]],
        ],
        ['id' => 'pb', 'type' => 'page_break'],
        [
            'id' => 'p2',
            'type' => 'paragraph',
            'align' => 'left',
            'runs' => [['text' => 'Pagina dois', 'fontFamily' => 'Arial', 'fontSizePt' => 11, 'color' => '#111827', 'bold' => false, 'italic' => false, 'underline' => false, 'strike' => false, 'background' => null, 'link' => null]],
        ],
    ];

    $binary = app(PrintLayoutPdfRenderer::class)->buildFromDesign($design, []);

    expect($binary)->toStartWith('%PDF');
    expect(substr_count($binary, '/Type /Page'))->toBeGreaterThanOrEqual(2);
});

test('pdf renderer renderiza preset enterprise sem erro', function () {
    $design = PrintLayoutPresets::enterpriseInvoice();
    $binary = app(PrintLayoutPdfRenderer::class)->buildFromDesign($design, [
        'empresa' => ['nome' => 'Gestão Hub Demo', 'documento' => '00.000.000/0001-00', 'logo' => ''],
        'parceiro' => ['nome' => 'Cliente SA'],
        'titulo' => ['numero' => 'FAT-1', 'vencimento' => '30/08/2026'],
        'totais' => ['total' => 'R$ 100,00'],
        'items' => [],
    ]);

    expect($binary)->toStartWith('%PDF');
});

test('pdf renderer renderiza recibo pdv termico com courier e itens multilinha', function () {
    $design = PrintLayoutPresets::for(PrintDocumentType::PdvReceipt);
    $binary = app(PrintLayoutPdfRenderer::class)->buildFromDesign($design, [
        'filial' => ['fantasia' => 'Obra Fácil', 'documento' => '12.345.678/0001-99', 'endereco' => 'Rua A, 1'],
        'documento' => ['numero' => 'VEN-42', 'emissao' => '01/09/2026 12:00'],
        'parceiro' => ['nome' => 'Cliente'],
        'pdv' => ['caixa' => 'Caixa 01', 'operador' => 'Admin', 'rodape' => 'Obrigado!', 'nao_fiscal' => 'Não documento fiscal'],
        'totais' => ['desconto' => 'R$ 0,00', 'total' => 'R$ 350,00'],
        'items' => [
            ['descricao' => "Betoneira 400L\n1,00 x R$ 350,00", 'total' => 350],
        ],
        'pagamentos' => [
            ['forma' => 'Dinheiro', 'valor' => 'R$ 350,00'],
        ],
        'data' => ['agora' => '01/09/2026 16:00'],
    ]);

    expect($binary)->toStartWith('%PDF');
    expect($binary)->toContain('/Courier');
});
