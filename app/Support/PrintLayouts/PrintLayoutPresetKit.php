<?php

namespace App\Support\PrintLayouts;

/**
 * Kit visual compartilhado — presets A4 profissionais (referência Lovable / Stripe Invoice).
 *
 * Princípios: hierarquia tipográfica, respiro generoso, acento pontual, tabelas leves,
 * totais como bloco de pagamento (não card genérico).
 */
final class PrintLayoutPresetKit
{
    /**
     * @return array<string, string>
     */
    public static function tokens(): array
    {
        return [
            'text' => '#0f172a',
            'muted' => '#64748b',
            'mutedLight' => '#94a3b8',
            'surface' => '#f8fafc',
            'surfaceAlt' => '#f1f5f9',
            'line' => '#e2e8f0',
            'lineStrong' => '#cbd5e1',
            'accent' => '#2563eb',
            'accentSoft' => '#eff6ff',
            'white' => '#ffffff',
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function a4Page(): array
    {
        $t = self::tokens();

        return PrintLayoutDesignNormalizer::normalize([
            'page' => [
                'widthMm' => 210,
                'heightMm' => 297,
                'orientation' => 'portrait',
                'margin' => ['topMm' => 18, 'rightMm' => 18, 'bottomMm' => 18, 'leftMm' => 18],
                'headerDistanceMm' => 10,
                'footerDistanceMm' => 10,
                'repeatHeader' => false,
                'differentFirstPage' => false,
                'differentOddEven' => false,
                'background' => $t['white'],
                'headerBand' => ['fill' => $t['accent'], 'heightMm' => 1.5],
                'defaultFontFamily' => 'Arial',
                'defaultFontSizePt' => 10,
                'defaultLineHeight' => 1.4,
                'defaultColor' => $t['text'],
            ],
        ]);
    }

    /**
     * Cabeçalho clássico: logo + empresa | metadados do documento (sem card).
     *
     * @return list<array<string, mixed>>
     */
    public static function letterhead(
        string $docLabel,
        string $docNumber = '{{documento.numero}}',
        string $docMeta = 'Emissão {{documento.emissao}}',
    ): array {
        $t = self::tokens();

        return [
            self::columns([
                [
                    'widthPct' => 30,
                    'blocks' => [[
                        'id' => (string) str()->uuid(),
                        'type' => 'image',
                        'src' => '{{empresa.logo}}',
                        'widthMm' => 32,
                        'align' => 'left',
                    ]],
                ],
                [
                    'widthPct' => 40,
                    'blocks' => [
                        self::paragraph('{{empresa.nome}}', ['bold' => true, 'fontSizePt' => 14, 'color' => $t['text'], 'spaceAfterPt' => 3]),
                        self::paragraph('CNPJ {{empresa.documento}}', ['fontSizePt' => 8.5, 'color' => $t['muted'], 'spaceAfterPt' => 1.5]),
                        self::paragraph('{{empresa.endereco}}', ['fontSizePt' => 8.5, 'color' => $t['muted'], 'lineHeight' => 1.3, 'spaceAfterPt' => 1]),
                        self::paragraph('{{empresa.telefone}} · {{empresa.email}}', ['fontSizePt' => 8, 'color' => $t['mutedLight'], 'spaceAfterPt' => 0]),
                    ],
                ],
                [
                    'widthPct' => 30,
                    'blocks' => [self::docMeta($docLabel, $docNumber, $docMeta)],
                ],
            ]),
            self::divider(['spaceBeforePt' => 8, 'spaceAfterPt' => 0, 'color' => $t['line']]),
        ];
    }

    /**
     * Metadados do documento — tipografia limpa, alinhada à direita.
     *
     * @return array<string, mixed>
     */
    public static function docMeta(string $label, string $number, ?string $meta = null): array
    {
        $t = self::tokens();

        return self::panel([
            self::paragraph($label, ['bold' => true, 'fontSizePt' => 8.5, 'color' => $t['accent'], 'align' => 'right', 'spaceAfterPt' => 4]),
            self::paragraph($number, ['bold' => true, 'fontSizePt' => 22, 'color' => $t['text'], 'align' => 'right', 'spaceAfterPt' => 3]),
            ...($meta !== null && $meta !== '' ? [
                self::paragraph($meta, ['fontSizePt' => 9, 'color' => $t['muted'], 'align' => 'right', 'spaceAfterPt' => 0]),
            ] : []),
        ], variant: 'ghost', align: 'right');
    }

    /** @deprecated Use docMeta() — alias para compatibilidade interna. */
    public static function docBadge(string $label, string $number, ?string $meta = null): array
    {
        return self::docMeta($label, $number, $meta);
    }

    /**
     * @param  list<array<string, mixed>>  $blocks
     * @return array<string, mixed>
     */
    public static function panel(array $blocks, string $variant = 'flat', string $align = 'left'): array
    {
        $t = self::tokens();

        if ($align !== 'left') {
            $blocks = array_map(function (array $block) use ($align) {
                if (($block['type'] ?? '') === 'paragraph') {
                    $block['align'] = $align;
                }

                return $block;
            }, $blocks);
        }

        return match ($variant) {
            'ghost' => [
                'id' => (string) str()->uuid(),
                'type' => 'box',
                'fill' => $t['white'],
                'fillGradient' => null,
                'border' => ['enabled' => false, 'color' => $t['line'], 'widthPt' => 0, 'sides' => 'TBLR'],
                'paddingMm' => ['topMm' => 0, 'rightMm' => 0, 'bottomMm' => 0, 'leftMm' => 0],
                'radiusMm' => 0,
                'shadow' => ['enabled' => false, 'color' => 'transparent', 'blurMm' => 0, 'offsetXMm' => 0, 'offsetYMm' => 0],
                'accentBar' => null,
                'blocks' => $blocks,
                'spaceAfterPt' => 0,
            ],
            'highlight' => [
                'id' => (string) str()->uuid(),
                'type' => 'box',
                'fill' => $t['accentSoft'],
                'fillGradient' => null,
                'border' => ['enabled' => true, 'color' => '#bfdbfe', 'widthPt' => 0.5, 'sides' => 'TBLR'],
                'paddingMm' => ['topMm' => 5, 'rightMm' => 5, 'bottomMm' => 5, 'leftMm' => 5],
                'radiusMm' => 2,
                'shadow' => ['enabled' => false, 'color' => 'transparent', 'blurMm' => 0, 'offsetXMm' => 0, 'offsetYMm' => 0],
                'accentBar' => ['side' => 'left', 'widthMm' => 1.5, 'color' => $t['accent']],
                'blocks' => $blocks,
                'spaceAfterPt' => 8,
            ],
            default => [
                'id' => (string) str()->uuid(),
                'type' => 'box',
                'fill' => $t['white'],
                'fillGradient' => null,
                'border' => ['enabled' => true, 'color' => $t['line'], 'widthPt' => 0.5, 'sides' => 'TBLR'],
                'paddingMm' => ['topMm' => 4, 'rightMm' => 4.5, 'bottomMm' => 4, 'leftMm' => 4.5],
                'radiusMm' => 1.5,
                'shadow' => ['enabled' => false, 'color' => 'transparent', 'blurMm' => 0, 'offsetXMm' => 0, 'offsetYMm' => 0],
                'accentBar' => null,
                'blocks' => $blocks,
                'spaceAfterPt' => 8,
            ],
        };
    }

    /**
     * @param  list<array<string, mixed>>  $blocks
     * @return array<string, mixed>
     */
    public static function card(array $blocks, ?string $accent = null, string $align = 'left'): array
    {
        if ($accent !== null) {
            $t = self::tokens();
            $panel = self::panel($blocks, variant: 'flat', align: $align);
            $panel['accentBar'] = ['side' => 'left', 'widthMm' => 1, 'color' => $accent];
            $panel['fill'] = $t['surface'];
            $panel['paddingMm'] = ['topMm' => 4, 'rightMm' => 4.5, 'bottomMm' => 4, 'leftMm' => 5];

            return $panel;
        }

        return self::panel($blocks, variant: 'flat', align: $align);
    }

    /**
     * @param  list<string>  $lines
     * @return array<string, mixed>
     */
    public static function partyCard(string $title, array $lines): array
    {
        $t = self::tokens();
        $blocks = [
            self::paragraph(mb_strtoupper($title, 'UTF-8'), ['bold' => true, 'fontSizePt' => 7.5, 'color' => $t['mutedLight'], 'spaceAfterPt' => 4]),
        ];

        foreach ($lines as $index => $line) {
            $isFirst = $index === 0;
            $blocks[] = self::paragraph($line, [
                'bold' => $isFirst,
                'fontSizePt' => $isFirst ? 11.5 : 9,
                'color' => $isFirst ? $t['text'] : $t['muted'],
                'spaceAfterPt' => $index === count($lines) - 1 ? 0 : 2,
                'lineHeight' => 1.35,
            ]);
        }

        return self::panel($blocks);
    }

    /**
     * @param  list<array{0: string, 1: string}>  $pairs
     * @return array<string, mixed>
     */
    public static function metaCard(string $title, array $pairs): array
    {
        $t = self::tokens();
        $blocks = [
            self::paragraph(mb_strtoupper($title, 'UTF-8'), ['bold' => true, 'fontSizePt' => 7.5, 'color' => $t['mutedLight'], 'spaceAfterPt' => 4]),
        ];

        foreach ($pairs as [$label, $value]) {
            $blocks[] = self::kvRow($label, $value, compact: true);
        }

        return self::panel($blocks);
    }

    /**
     * Destaque de valor — o número mais importante da página.
     *
     * @return list<array<string, mixed>>
     */
    public static function amountHero(string $label, string $amount, ?string $subtitle = null): array
    {
        $t = self::tokens();
        $blocks = [
            self::paragraph($label, ['fontSizePt' => 8.5, 'color' => $t['muted'], 'spaceAfterPt' => 2]),
            self::paragraph($amount, ['bold' => true, 'fontSizePt' => 26, 'color' => $t['text'], 'spaceAfterPt' => $subtitle ? 2 : 0]),
        ];

        if ($subtitle !== null && $subtitle !== '') {
            $blocks[] = self::paragraph($subtitle, ['fontSizePt' => 9.5, 'color' => $t['accent'], 'bold' => true, 'spaceAfterPt' => 0]);
        }

        return [self::panel($blocks, variant: 'highlight')];
    }

    /**
     * @return list<array<string, mixed>>
     */
    public static function sectionLabel(string $text): array
    {
        $t = self::tokens();

        return [
            self::paragraph(mb_strtoupper($text, 'UTF-8'), [
                'bold' => true,
                'fontSizePt' => 7.5,
                'color' => $t['mutedLight'],
                'spaceBeforePt' => 10,
                'spaceAfterPt' => 4,
            ]),
            self::divider(['color' => $t['lineStrong'], 'thicknessPt' => 0.5, 'spaceBeforePt' => 0, 'spaceAfterPt' => 6]),
        ];
    }

    /**
     * Seções sensíveis a testes — mantém capitalização original.
     *
     * @return list<array<string, mixed>>
     */
    public static function sectionLabelExact(string $text): array
    {
        $t = self::tokens();

        return [
            self::paragraph($text, [
                'bold' => true,
                'fontSizePt' => 8,
                'color' => $t['muted'],
                'spaceBeforePt' => 10,
                'spaceAfterPt' => 4,
            ]),
            self::divider(['color' => $t['lineStrong'], 'thicknessPt' => 0.5, 'spaceBeforePt' => 0, 'spaceAfterPt' => 6]),
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $columns
     * @return array<string, mixed>
     */
    public static function hairlineTable(string $dataSource, array $columns): array
    {
        $t = self::tokens();
        $cellStyle = ['fontFamily' => 'Arial', 'fontSizePt' => 9.5, 'color' => $t['text']];

        $normalizedColumns = array_map(function (array $col) use ($t, $cellStyle) {
            $col['headerBackground'] = $t['surfaceAlt'];
            $col['cellStyle'] = $cellStyle;

            return $col;
        }, $columns);

        return [
            'id' => (string) str()->uuid(),
            'type' => 'table',
            'dataSource' => $dataSource,
            'showHeader' => true,
            'zebra' => true,
            'borders' => true,
            'border' => [
                'enabled' => true,
                'color' => $t['line'],
                'widthPt' => 0.4,
                'outer' => false,
                'horizontal' => true,
                'vertical' => false,
            ],
            'spaceBeforePt' => 0,
            'spaceAfterPt' => 10,
            'columns' => $normalizedColumns,
            'rows' => [],
            'totals' => ['enabled' => false, 'fields' => []],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function itemsTable(): array
    {
        return self::hairlineTable('items', [
            ['id' => 'c1', 'label' => 'Cód.', 'field' => 'codigo', 'widthPct' => 10, 'align' => 'left', 'format' => 'text', 'visible' => true],
            ['id' => 'c2', 'label' => 'Descrição', 'field' => 'descricao', 'widthPct' => 34, 'align' => 'left', 'format' => 'text', 'visible' => true],
            ['id' => 'c3', 'label' => 'Un.', 'field' => 'unidade', 'widthPct' => 8, 'align' => 'center', 'format' => 'text', 'visible' => true],
            ['id' => 'c4', 'label' => 'Qtd.', 'field' => 'quantidade', 'widthPct' => 12, 'align' => 'right', 'format' => 'qty', 'visible' => true],
            ['id' => 'c5', 'label' => 'Unit.', 'field' => 'valor_unitario', 'widthPct' => 16, 'align' => 'right', 'format' => 'money', 'visible' => true],
            ['id' => 'c6', 'label' => 'Total', 'field' => 'total', 'widthPct' => 20, 'align' => 'right', 'format' => 'money', 'visible' => true],
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public static function fiscalItemsTable(): array
    {
        return self::hairlineTable('fiscal_items', [
            ['id' => 'c1', 'label' => 'Descrição', 'field' => 'descricao', 'widthPct' => 28, 'align' => 'left', 'format' => 'text', 'visible' => true],
            ['id' => 'c2', 'label' => 'NCM', 'field' => 'ncm', 'widthPct' => 10, 'align' => 'left', 'format' => 'text', 'visible' => true],
            ['id' => 'c3', 'label' => 'CFOP', 'field' => 'cfop', 'widthPct' => 8, 'align' => 'left', 'format' => 'text', 'visible' => true],
            ['id' => 'c4', 'label' => 'Un.', 'field' => 'unidade', 'widthPct' => 7, 'align' => 'center', 'format' => 'text', 'visible' => true],
            ['id' => 'c5', 'label' => 'Qtd.', 'field' => 'quantidade', 'widthPct' => 10, 'align' => 'right', 'format' => 'qty', 'visible' => true],
            ['id' => 'c6', 'label' => 'Unit.', 'field' => 'valor_unitario', 'widthPct' => 14, 'align' => 'right', 'format' => 'money', 'visible' => true],
            ['id' => 'c7', 'label' => 'Total', 'field' => 'total', 'widthPct' => 15, 'align' => 'right', 'format' => 'money', 'visible' => true],
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public static function settlementsTable(): array
    {
        return self::hairlineTable('settlements', [
            ['id' => 'c1', 'label' => 'Data', 'field' => 'data', 'widthPct' => 22, 'align' => 'left', 'format' => 'date', 'visible' => true],
            ['id' => 'c2', 'label' => 'Valor', 'field' => 'valor', 'widthPct' => 22, 'align' => 'right', 'format' => 'money', 'visible' => true],
            ['id' => 'c3', 'label' => 'Forma', 'field' => 'forma', 'widthPct' => 28, 'align' => 'left', 'format' => 'text', 'visible' => true],
            ['id' => 'c4', 'label' => 'Conta', 'field' => 'conta', 'widthPct' => 28, 'align' => 'left', 'format' => 'text', 'visible' => true],
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public static function titlesTable(): array
    {
        return self::hairlineTable('titles', [
            ['id' => 'c1', 'label' => 'Descrição', 'field' => 'descricao', 'widthPct' => 30, 'align' => 'left', 'format' => 'text', 'visible' => true],
            ['id' => 'c2', 'label' => 'Parcela', 'field' => 'parcela', 'widthPct' => 12, 'align' => 'center', 'format' => 'text', 'visible' => true],
            ['id' => 'c3', 'label' => 'Vencimento', 'field' => 'vencimento', 'widthPct' => 18, 'align' => 'left', 'format' => 'date', 'visible' => true],
            ['id' => 'c4', 'label' => 'Valor', 'field' => 'valor', 'widthPct' => 18, 'align' => 'right', 'format' => 'money', 'visible' => true],
            ['id' => 'c5', 'label' => 'Saldo', 'field' => 'saldo', 'widthPct' => 22, 'align' => 'right', 'format' => 'money', 'visible' => true],
        ]);
    }

    /**
     * Resumo financeiro estilo Stripe — alinhado à direita, total em destaque.
     *
     * @param  list<array{0: string, 1: string}>  $rows
     * @return array<string, mixed>
     */
    public static function totalsBox(array $rows, ?string $totalLabel = 'Total', ?string $totalValue = '{{totais.total}}'): array
    {
        return self::totalsSummary($rows, $totalLabel, $totalValue);
    }

    /**
     * @param  list<array{0: string, 1: string}>  $rows
     * @return array<string, mixed>
     */
    public static function totalsSummary(array $rows, ?string $totalLabel = 'Total', ?string $totalValue = '{{totais.total}}'): array
    {
        $t = self::tokens();
        $blocks = [];

        foreach ($rows as [$label, $value]) {
            $blocks[] = self::kvRow($label, $value, compact: true);
        }

        if ($totalLabel !== null && $totalValue !== null) {
            $blocks[] = self::divider(['spaceBeforePt' => 6, 'spaceAfterPt' => 6, 'color' => $t['lineStrong']]);
            $blocks[] = self::paragraph($totalLabel, ['fontSizePt' => 9, 'color' => $t['muted'], 'align' => 'right', 'spaceAfterPt' => 2]);
            $blocks[] = self::paragraph($totalValue, ['bold' => true, 'fontSizePt' => 20, 'color' => $t['text'], 'align' => 'right', 'spaceAfterPt' => 0]);
        }

        return self::panel($blocks, variant: 'flat', align: 'right');
    }

    /**
     * @return list<array<string, mixed>>
     */
    public static function legalFooter(): array
    {
        $t = self::tokens();

        return [
            self::divider(['spaceBeforePt' => 12, 'spaceAfterPt' => 6, 'color' => $t['line']]),
            self::paragraph('{{empresa.nome}} · {{empresa.telefone}} · {{empresa.email}}', [
                'fontSizePt' => 8,
                'color' => $t['mutedLight'],
                'align' => 'center',
                'spaceAfterPt' => 2,
            ]),
            self::pagenum(),
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    public static function dualSignatures(): array
    {
        return [
            self::spacer(10),
            self::columns([
                [
                    'widthPct' => 50,
                    'blocks' => [self::signatureBlock('Contratada', '{{filial.nome}}')],
                ],
                [
                    'widthPct' => 50,
                    'blocks' => [self::signatureBlock('Contratante', '{{parceiro.nome}}')],
                ],
            ]),
        ];
    }

    /**
     * @param  list<array{0: string, 1: string}>  $totalRows
     * @return list<array<string, mixed>>
     */
    public static function notesAndTotals(
        array $totalRows,
        ?string $totalLabel = 'Total',
        ?string $totalValue = '{{totais.total}}',
    ): array {
        $t = self::tokens();

        return [
            self::columns([
                [
                    'widthPct' => 52,
                    'blocks' => [
                        self::panel([
                            self::paragraph('OBSERVAÇÕES', ['bold' => true, 'fontSizePt' => 7.5, 'color' => $t['mutedLight'], 'spaceAfterPt' => 4]),
                            self::paragraph('{{documento.observacoes}}', ['fontSizePt' => 9.5, 'color' => $t['text'], 'lineHeight' => 1.4, 'spaceAfterPt' => 0]),
                        ]),
                    ],
                ],
                [
                    'widthPct' => 48,
                    'blocks' => [self::totalsSummary($totalRows, $totalLabel, $totalValue)],
                ],
            ]),
        ];
    }

    /**
     * Colunas padrão: parte (cliente/fornecedor) + metadados.
     *
     * @param  list<string>  $partyLines
     * @param  list<array{0: string, 1: string}>  $metaPairs
     * @return array<string, mixed>
     */
    public static function partyMetaColumns(string $partyTitle, array $partyLines, string $metaTitle, array $metaPairs): array
    {
        return self::columns([
            [
                'widthPct' => 52,
                'blocks' => [self::partyCard($partyTitle, $partyLines)],
            ],
            [
                'widthPct' => 48,
                'blocks' => [self::metaCard($metaTitle, $metaPairs)],
            ],
        ]);
    }

    /**
     * Totais alinhados à direita (coluna vazia + resumo).
     *
     * @param  list<array{0: string, 1: string}>  $rows
     * @return array<string, mixed>
     */
    public static function totalsColumn(array $rows, ?string $totalLabel = 'Total', ?string $totalValue = '{{totais.total}}'): array
    {
        return self::columns([
            ['widthPct' => 52, 'blocks' => []],
            [
                'widthPct' => 48,
                'blocks' => [self::totalsSummary($rows, $totalLabel, $totalValue)],
            ],
        ]);
    }

    /**
     * Documentos comerciais: partes + hero + itens + observações/totais.
     *
     * @param  list<string>  $partyLines
     * @param  list<array{0: string, 1: string}>  $metaPairs
     * @param  list<array{0: string, 1: string}>  $totalRows
     * @return list<array<string, mixed>>
     */
    public static function commercialItemsBody(
        string $partyTitle,
        array $partyLines,
        string $metaTitle,
        array $metaPairs,
        array $totalRows,
        ?string $heroLabel = 'Valor total',
        ?string $heroAmount = '{{totais.total}}',
        ?string $heroSubtitle = null,
    ): array {
        return [
            self::spacer(4),
            self::partyMetaColumns($partyTitle, $partyLines, $metaTitle, $metaPairs),
            ...self::amountHero($heroLabel, $heroAmount, $heroSubtitle),
            ...self::sectionLabel('Itens'),
            self::itemsTable(),
            ...self::notesAndTotals($totalRows),
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    public static function shipmentBody(): array
    {
        $t = self::tokens();

        return [
            self::spacer(4),
            self::partyMetaColumns(
                'Cliente',
                ['{{parceiro.nome}}', '{{parceiro.documento}}', '{{parceiro.endereco}}'],
                'Envio',
                [
                    ['Locação', '{{locacao.numero}}'],
                    ['Depósito', '{{documento.deposito}}'],
                    ['Previsto', '{{documento.previsto}}'],
                    ['Enviado em', '{{documento.emissao}}'],
                    ['Transportadora', '{{transportadora.nome}}'],
                ],
            ),
            ...self::sectionLabel('Itens'),
            self::shipmentItemsTable(),
            self::panel([
                self::paragraph('OBSERVAÇÕES', ['bold' => true, 'fontSizePt' => 7.5, 'color' => $t['mutedLight'], 'spaceAfterPt' => 4]),
                self::paragraph('{{documento.observacoes}}', ['fontSizePt' => 9.5, 'color' => $t['text'], 'lineHeight' => 1.4, 'spaceAfterPt' => 0]),
            ]),
            self::signatureBlock('Recebido por', '{{parceiro.nome}}'),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function shipmentItemsTable(): array
    {
        return self::hairlineTable('items', [
            ['id' => 'c1', 'label' => 'Cód.', 'field' => 'codigo', 'widthPct' => 14, 'align' => 'left', 'format' => 'text', 'visible' => true],
            ['id' => 'c2', 'label' => 'Descrição', 'field' => 'descricao', 'widthPct' => 44, 'align' => 'left', 'format' => 'text', 'visible' => true],
            ['id' => 'c3', 'label' => 'Série', 'field' => 'serie', 'widthPct' => 18, 'align' => 'left', 'format' => 'text', 'visible' => true],
            ['id' => 'c4', 'label' => 'Un.', 'field' => 'unidade', 'widthPct' => 8, 'align' => 'center', 'format' => 'text', 'visible' => true],
            ['id' => 'c5', 'label' => 'Qtd.', 'field' => 'quantidade', 'widthPct' => 16, 'align' => 'right', 'format' => 'qty', 'visible' => true],
        ]);
    }

    /**
     * @return list<array<string, mixed>>
     */
    public static function receiptBody(): array
    {
        return [
            self::spacer(4),
            ...self::amountHero('Valor recebido', '{{recibo.total_recebido}}', 'RECIBO DE PAGAMENTO'),
            ...self::sectionLabel('Recebemos de'),
            self::partyCard('Pagador', ['{{parceiro.nome}}', '{{parceiro.documento}}']),
            ...self::sectionLabel('Referente a'),
            self::paragraph('{{titulo.descricao}}', ['fontSizePt' => 10.5, 'lineHeight' => 1.4]),
            self::metaCard('Detalhes', [
                ['Título', '{{titulo.numero}}'],
                ['Valor original', '{{titulo.valor}}'],
                ['Saldo em aberto', '{{recibo.saldo_aberto}}'],
            ]),
            ...self::sectionLabelExact('Baixas registradas'),
            self::settlementsTable(),
            self::totalsColumn([], 'Total recebido', '{{recibo.total_recebido}}'),
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    public static function fiscalBody(): array
    {
        return [
            self::spacer(4),
            self::metaCard('Identificação fiscal', [
                ['Status', '{{fiscal.status}}'],
                ['Chave de acesso', '{{fiscal.chave}}'],
                ['Protocolo', '{{fiscal.protocolo}}'],
                ['Autorizado em', '{{fiscal.autorizado_em}}'],
            ]),
            self::columns([
                [
                    'widthPct' => 50,
                    'blocks' => [
                        self::partyCard('Emitente', [
                            '{{filial.nome}}',
                            '{{filial.documento}}',
                            '{{filial.endereco}}',
                        ]),
                    ],
                ],
                [
                    'widthPct' => 50,
                    'blocks' => [
                        self::partyCard('Destinatário', [
                            '{{parceiro.nome}}',
                            '{{parceiro.documento}}',
                            '{{parceiro.endereco}}',
                        ]),
                    ],
                ],
            ]),
            ...self::amountHero('Valor líquido', '{{totais.liquido}}', '{{fiscal.tipo}} · Série {{fiscal.serie}}'),
            ...self::sectionLabel('Itens fiscais'),
            self::fiscalItemsTable(),
            self::totalsColumn([
                ['Subtotal', '{{totais.subtotal}}'],
                ['Impostos', '{{totais.impostos}}'],
                ['Retenção', '{{totais.retencao}}'],
                ['Líquido', '{{totais.liquido}}'],
            ], 'Total', '{{totais.liquido}}'),
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    public static function paymentTitlesBody(string $beneficiaryTitle = 'Beneficiário'): array
    {
        return [
            self::spacer(4),
            self::columns([
                [
                    'widthPct' => 50,
                    'blocks' => [
                        self::partyCard($beneficiaryTitle, [
                            '{{empresa.nome}}',
                            '{{empresa.documento}}',
                        ]),
                    ],
                ],
                [
                    'widthPct' => 50,
                    'blocks' => [
                        self::partyCard('Pagador', [
                            '{{parceiro.nome}}',
                            '{{parceiro.documento}}',
                        ]),
                    ],
                ],
            ]),
            ...self::amountHero('Valor total', '{{totais.total}}'),
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    public static function boletoBody(): array
    {
        return [
            ...self::paymentTitlesBody(),
            self::metaCard('Dados bancários', [
                ['Linha digitável', '{{boleto.linha}}'],
                ['Nosso número', '{{boleto.nosso_numero}}'],
                ['Quantidade de títulos', '{{boleto.quantidade}}'],
            ]),
            ...self::sectionLabel('Títulos'),
            self::titlesTable(),
            self::totalsColumn([], 'Total', '{{totais.total}}'),
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    public static function carneBody(): array
    {
        return [
            ...self::paymentTitlesBody(),
            ...self::sectionLabel('Parcelas'),
            self::titlesTable(),
            self::totalsColumn([], 'Total', '{{totais.total}}'),
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    public static function contractBody(): array
    {
        return [
            self::spacer(4),
            self::columns([
                [
                    'widthPct' => 50,
                    'blocks' => [
                        self::partyCard('Contratante', [
                            '{{parceiro.nome}}',
                            '{{parceiro.documento}}',
                        ]),
                    ],
                ],
                [
                    'widthPct' => 50,
                    'blocks' => [
                        self::partyCard('Contratada', [
                            '{{filial.nome}}',
                            '{{filial.documento}}',
                        ]),
                    ],
                ],
            ]),
            self::metaCard('Vigência', [
                ['Início', '{{contrato.inicio}}'],
                ['Término', '{{contrato.fim}}'],
            ]),
            ...self::sectionLabel('Cláusulas'),
            self::paragraph('{{contrato.clausulas}}', ['fontSizePt' => 10.5, 'lineHeight' => 1.4, 'align' => 'justify']),
            self::spacer(10),
            self::signatureBlock('Contratada', '{{filial.nome}}'),
            self::spacer(8),
            self::signatureBlock('Contratante', '{{parceiro.nome}}'),
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    public static function serviceOrderBody(): array
    {
        return [
            self::spacer(4),
            self::partyMetaColumns('Cliente', [
                '{{parceiro.nome}}',
                '{{parceiro.documento}}',
                '{{parceiro.telefone}}',
            ], 'O.S.', [
                ['Prioridade', '{{os.prioridade}}'],
                ['Entrada', '{{os.entrada}}'],
                ['Saída prevista', '{{os.saida}}'],
                ['Técnicos', '{{os.tecnicos}}'],
            ]),
            ...self::amountHero('Total da O.S.', '{{totais.total}}'),
            ...self::sectionLabel('Equipamentos'),
            self::panel([
                self::paragraph('{{os.equipamentos}}', ['fontSizePt' => 9.5, 'lineHeight' => 1.4, 'spaceAfterPt' => 0]),
            ]),
            ...self::sectionLabel('Laudo técnico'),
            self::panel([
                self::paragraph('{{os.laudo}}', ['fontSizePt' => 9.5, 'lineHeight' => 1.4, 'spaceAfterPt' => 0]),
            ]),
            ...self::sectionLabel('Itens e serviços'),
            self::itemsTable(),
            self::totalsColumn([
                ['Mão de obra', '{{totais.mao_obra}}'],
                ['Peças', '{{totais.pecas}}'],
                ['Outros', '{{totais.outros}}'],
            ], 'Total', '{{totais.total}}'),
        ];
    }

    /**
     * Fatura: partes + valor em aberto + tabela + totais.
     *
     * @return list<array<string, mixed>>
     */
    public static function invoiceBody(): array
    {
        return [
            self::spacer(4),
            self::partyMetaColumns('Cliente', [
                '{{parceiro.nome}}',
                '{{parceiro.documento}}',
                '{{parceiro.endereco}}',
            ], 'Documento', [
                ['Número', '{{titulo.numero}}'],
                ['Vencimento', '{{titulo.vencimento}}'],
                ['Parcela', '{{titulo.parcela_label}}'],
                ['Forma de pagamento', '{{titulo.forma_pagamento}}'],
            ]),
            ...self::amountHero('Valor em aberto', '{{totais.saldo}}', 'Vencimento {{titulo.vencimento}}'),
            ...self::sectionLabel('Itens'),
            self::itemsTable(),
            self::totalsColumn([
                ['Valor', '{{totais.valor}}'],
                ['Pago', '{{totais.pago}}'],
                ['Saldo', '{{totais.saldo}}'],
            ], 'Total', '{{totais.saldo}}'),
        ];
    }

    /**
     * @param  list<array{widthPct: float, blocks: list<array<string, mixed>>}>  $columns
     * @return array<string, mixed>
     */
    public static function columns(array $columns): array
    {
        return [
            'id' => (string) str()->uuid(),
            'type' => 'columns',
            'gapMm' => 5,
            'verticalAlign' => 'top',
            'columns' => $columns,
            'spaceAfterPt' => 8,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function spacer(float $heightMm = 4): array
    {
        return [
            'id' => (string) str()->uuid(),
            'type' => 'spacer',
            'heightMm' => $heightMm,
        ];
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    public static function divider(array $overrides = []): array
    {
        $t = self::tokens();

        return array_merge([
            'id' => (string) str()->uuid(),
            'type' => 'divider',
            'color' => $t['line'],
            'thicknessPt' => 0.5,
            'widthPct' => 100,
            'lineStyle' => 'solid',
            'spaceBeforePt' => 0,
            'spaceAfterPt' => 8,
        ], $overrides);
    }

    /**
     * @return array<string, mixed>
     */
    public static function pagenum(): array
    {
        return [
            'id' => (string) str()->uuid(),
            'type' => 'pagenum',
            'format' => '{pagina} / {paginas}',
            'align' => 'right',
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function signatureBlock(string $label = 'Assinatura', string $namePlaceholder = '{{parceiro.nome}}'): array
    {
        return [
            'id' => (string) str()->uuid(),
            'type' => 'signature',
            'label' => $label,
            'namePlaceholder' => $namePlaceholder,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function kvRow(string $label, string $value, bool $compact = false): array
    {
        $t = self::tokens();

        return [
            'id' => (string) str()->uuid(),
            'type' => 'kv',
            'label' => $label,
            'value' => $value,
            'labelColor' => $t['muted'],
            'valueColor' => $t['text'],
            'valueBold' => false,
            'fontFamily' => 'Arial',
            'fontSizePt' => $compact ? 9 : 9.5,
            'spaceAfterPt' => $compact ? 3 : 2,
        ];
    }

    /**
     * @param  array<string, mixed>  $style
     * @return array<string, mixed>
     */
    public static function paragraph(string $text, array $style = []): array
    {
        $t = self::tokens();
        $runs = [];

        if (preg_match_all('/\{\{[^}]+\}\}/', $text, $matches)) {
            $parts = preg_split('/(\{\{[^}]+\}\})/', $text, -1, PREG_SPLIT_DELIM_CAPTURE | PREG_SPLIT_NO_EMPTY) ?: [];
            foreach ($parts as $part) {
                if (preg_match('/^\{\{(.+)\}\}$/', $part, $m)) {
                    $runs[] = ['type' => 'placeholder', 'path' => $m[1]];
                } elseif ($part !== '') {
                    $runs[] = self::run($part, $style);
                }
            }
        } else {
            $runs[] = self::run($text, $style);
        }

        return [
            'id' => (string) str()->uuid(),
            'type' => 'paragraph',
            'align' => $style['align'] ?? 'left',
            'spaceBeforePt' => (float) ($style['spaceBeforePt'] ?? 0),
            'spaceAfterPt' => (float) ($style['spaceAfterPt'] ?? 6),
            'lineHeight' => (float) ($style['lineHeight'] ?? 1.4),
            'indentLeftMm' => 0,
            'indentRightMm' => 0,
            'indentFirstMm' => 0,
            'runs' => $runs,
        ];
    }

    /**
     * @param  array<string, mixed>  $style
     * @return array<string, mixed>
     */
    private static function run(string $text, array $style = []): array
    {
        $t = self::tokens();

        return [
            'text' => $text,
            'bold' => (bool) ($style['bold'] ?? false),
            'italic' => (bool) ($style['italic'] ?? false),
            'underline' => false,
            'strike' => false,
            'color' => $style['color'] ?? $t['text'],
            'background' => null,
            'fontFamily' => PrintLayoutStyleMap::normalizeFont($style['fontFamily'] ?? 'Arial'),
            'fontSizePt' => (float) ($style['fontSizePt'] ?? 10),
            'link' => null,
        ];
    }
}
