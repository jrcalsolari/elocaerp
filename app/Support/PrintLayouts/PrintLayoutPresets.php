<?php

namespace App\Support\PrintLayouts;

use App\Enums\PrintDocumentType;

final class PrintLayoutPresets
{
    /**
     * @return array<string, mixed>
     */
    public static function for(PrintDocumentType $type): array
    {
        return match ($type) {
            PrintDocumentType::Invoice => self::invoice(),
            PrintDocumentType::Receipt => self::receipt(),
            PrintDocumentType::Fiscal => self::fiscal(),
            PrintDocumentType::Boleto => self::boleto(),
            PrintDocumentType::Carne => self::carne(),
            PrintDocumentType::Contract => self::contract(),
            PrintDocumentType::PdvReceipt => self::pdvReceipt(),
            PrintDocumentType::Quotation => self::offerCommercial($type),
            PrintDocumentType::Proposal => self::offerCommercial($type),
            PrintDocumentType::Rental => self::rentalCommercial(),
            PrintDocumentType::Sale => self::saleCommercial(),
            PrintDocumentType::PurchaseOrder => self::purchaseOrderCommercial(),
            PrintDocumentType::ServiceOrder => self::serviceOrderCommercial(),
            PrintDocumentType::Shipment => self::shipmentRomaneio(),
        };
    }

    /**
     * Monta layout A4 padrão com header/footer profissionais.
     *
     * @param  list<array<string, mixed>>  $headerBlocks
     * @param  list<array<string, mixed>>  $bodyBlocks
     * @return array<string, mixed>
     */
    private static function a4Document(array $headerBlocks, array $bodyBlocks): array
    {
        $k = PrintLayoutPresetKit::class;
        $design = $k::a4Page();
        $design['header']['default']['blocks'] = $headerBlocks;
        $design['body']['blocks'] = $bodyBlocks;
        $design['footer']['default']['blocks'] = $k::legalFooter();

        return PrintLayoutDesignNormalizer::normalize($design);
    }

    /** @return list<array{0: string, 1: string}>} */
    private static function commercialTotalRows(): array
    {
        return [
            ['Subtotal', '{{totais.subtotal}}'],
            ['Desconto', '{{totais.desconto}}'],
            ['Frete', '{{totais.frete}}'],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private static function invoice(): array
    {
        return self::enterpriseInvoice();
    }

    /**
     * Preset profissional — fatura A4.
     *
     * @return array<string, mixed>
     */
    public static function enterpriseInvoice(): array
    {
        $k = PrintLayoutPresetKit::class;

        return self::a4Document(
            $k::letterhead('FATURA', '{{titulo.numero}}', 'Vencimento {{titulo.vencimento}}'),
            $k::invoiceBody(),
        );
    }

    /**
     * Preset profissional — orçamento / proposta / locação.
     *
     * @return array<string, mixed>
     */
    public static function enterpriseCommercial(PrintDocumentType $type): array
    {
        return self::offerCommercial($type);
    }

    /**
     * @return array<string, mixed>
     */
    private static function offerCommercial(PrintDocumentType $type): array
    {
        $k = PrintLayoutPresetKit::class;
        $label = mb_strtoupper($type->label(), 'UTF-8');
        $validityLabel = match ($type) {
            PrintDocumentType::Quotation => 'Validade do orçamento',
            PrintDocumentType::Proposal => 'Validade da proposta',
            default => 'Validade',
        };

        return self::a4Document(
            $k::letterhead($label),
            $k::commercialItemsBody(
                'Cliente',
                ['{{parceiro.nome}}', '{{parceiro.documento}}', '{{parceiro.endereco}}'],
                'Informações',
                [
                    [$validityLabel, '{{documento.validade}}'],
                    ['Vendedor', '{{vendedor.nome}}'],
                    ['Depósito', '{{documento.deposito}}'],
                    ['Canal', '{{documento.canal}}'],
                ],
                self::commercialTotalRows(),
                'Valor total',
                '{{totais.total}}',
                $validityLabel.': {{documento.validade}}',
            ),
        );
    }

    /**
     * @return array<string, mixed>
     */
    private static function rentalCommercial(): array
    {
        $k = PrintLayoutPresetKit::class;

        return self::a4Document(
            $k::letterhead('LOCAÇÃO'),
            $k::commercialItemsBody(
                'Cliente',
                ['{{parceiro.nome}}', '{{parceiro.documento}}', '{{parceiro.endereco}}'],
                'Período e operação',
                [
                    ['Início', '{{documento.inicio}}'],
                    ['Fim', '{{documento.fim}}'],
                    ['Vendedor', '{{vendedor.nome}}'],
                    ['Depósito', '{{documento.deposito}}'],
                ],
                self::commercialTotalRows(),
                'Valor total',
                '{{totais.total}}',
                'Período {{documento.inicio}} a {{documento.fim}}',
            ),
        );
    }

    /**
     * @return array<string, mixed>
     */
    private static function saleCommercial(): array
    {
        $k = PrintLayoutPresetKit::class;

        return self::a4Document(
            $k::letterhead('VENDA'),
            $k::commercialItemsBody(
                'Cliente',
                ['{{parceiro.nome}}', '{{parceiro.documento}}', '{{parceiro.endereco}}'],
                'Informações',
                [
                    ['Pedido de compra', '{{documento.pedido_compra}}'],
                    ['Vendedor', '{{vendedor.nome}}'],
                    ['Depósito', '{{documento.deposito}}'],
                    ['Canal', '{{documento.canal}}'],
                ],
                self::commercialTotalRows(),
            ),
        );
    }

    /**
     * @return array<string, mixed>
     */
    private static function purchaseOrderCommercial(): array
    {
        $k = PrintLayoutPresetKit::class;

        return self::a4Document(
            $k::letterhead('PEDIDO DE COMPRA'),
            $k::commercialItemsBody(
                'Fornecedor',
                ['{{parceiro.nome}}', '{{parceiro.documento}}', '{{parceiro.endereco}}'],
                'Documento',
                [
                    ['Status', '{{documento.status}}'],
                    ['Emissão', '{{documento.emissao}}'],
                ],
                self::commercialTotalRows(),
            ),
        );
    }

    /**
     * @return array<string, mixed>
     */
    private static function serviceOrderCommercial(): array
    {
        $k = PrintLayoutPresetKit::class;

        return self::a4Document(
            $k::letterhead('ORDEM DE SERVIÇO'),
            $k::serviceOrderBody(),
        );
    }

    /**
     * @return array<string, mixed>
     */
    private static function shipmentRomaneio(): array
    {
        $k = PrintLayoutPresetKit::class;

        return self::a4Document(
            $k::letterhead('ROMANEIO DE ENVIO', '{{locacao.numero}}', 'Depósito {{documento.deposito}}'),
            $k::shipmentBody(),
        );
    }

    /**
     * @return array<string, mixed>
     */
    private static function receipt(): array
    {
        $k = PrintLayoutPresetKit::class;

        return self::a4Document(
            $k::letterhead('RECIBO DE PAGAMENTO', '{{titulo.numero}}', '{{recibo.data}}'),
            $k::receiptBody(),
        );
    }

    /**
     * @return array<string, mixed>
     */
    private static function fiscal(): array
    {
        $k = PrintLayoutPresetKit::class;

        return self::a4Document(
            $k::letterhead('{{fiscal.tipo}}', '{{fiscal.numero}}', 'Série {{fiscal.serie}} · {{fiscal.emissao}}'),
            $k::fiscalBody(),
        );
    }

    /**
     * @return array<string, mixed>
     */
    private static function boleto(): array
    {
        $k = PrintLayoutPresetKit::class;

        return self::a4Document(
            $k::letterhead('BOLETO BANCÁRIO'),
            $k::boletoBody(),
        );
    }

    /**
     * @return array<string, mixed>
     */
    private static function carne(): array
    {
        $k = PrintLayoutPresetKit::class;

        return self::a4Document(
            $k::letterhead('CARNÊ DE PARCELAS'),
            $k::carneBody(),
        );
    }

    /**
     * @return array<string, mixed>
     */
    private static function contract(): array
    {
        $k = PrintLayoutPresetKit::class;

        return self::a4Document(
            $k::letterhead('CONTRATO', '{{documento.numero}}', 'Vigência {{contrato.inicio}} a {{contrato.fim}}'),
            $k::contractBody(),
        );
    }

    /**
     * @return array<string, mixed>
     */
    private static function pdvReceipt(): array
    {
        $design = PrintLayoutDesignNormalizer::normalize([
            'page' => [
                'widthMm' => 80,
                'heightMm' => 297,
                'orientation' => 'portrait',
                'margin' => ['topMm' => 4, 'rightMm' => 3, 'bottomMm' => 4, 'leftMm' => 3],
                'headerDistanceMm' => 4,
                'footerDistanceMm' => 4,
                'repeatHeader' => false,
                'differentFirstPage' => false,
                'differentOddEven' => false,
                'defaultFontFamily' => 'Courier New',
                'defaultFontSizePt' => 9,
                'defaultLineHeight' => 1.35,
                'defaultColor' => '#111111',
            ],
        ]);

        $design['header']['default']['blocks'] = [
            self::pdvParagraph('{{filial.fantasia}}', ['bold' => true, 'align' => 'center']),
            self::pdvParagraph('CNPJ: {{filial.documento}}', ['align' => 'center', 'color' => '#555555']),
            self::pdvParagraph('{{filial.endereco}}', ['align' => 'center', 'color' => '#555555']),
        ];
        $design['body']['blocks'] = [
            self::pdvDivider(),
            self::pdvParagraph('RECIBO DE VENDA', ['bold' => true, 'align' => 'center']),
            self::pdvParagraph('{{pdv.nao_fiscal}}', ['align' => 'center', 'color' => '#555555']),
            self::pdvDivider(),
            self::pdvKvRow('Venda', '{{documento.numero}}', true),
            self::pdvKvRow('Data', '{{documento.emissao}}'),
            self::pdvKvRow('Caixa', '{{pdv.caixa}}'),
            self::pdvKvRow('Operador', '{{pdv.operador}}'),
            self::pdvKvRow('Cliente', '{{parceiro.nome}}'),
            self::pdvDivider(),
            self::pdvItemsTable(),
            self::pdvDivider(),
            self::pdvKvRow('Desconto', '{{totais.desconto}}'),
            self::pdvKvRow('TOTAL', '{{totais.total}}', true, 12),
            self::pdvDivider(),
            self::pdvParagraph('Pagamento', ['bold' => true, 'spaceBeforePt' => 4]),
            self::pdvPagamentosTable(),
            self::pdvParagraph('{{pdv.rodape}}', ['align' => 'center', 'color' => '#555555', 'spaceBeforePt' => 6]),
            self::pdvDivider(),
            self::pdvParagraph('Gestão Hub · {{data.agora}}', ['align' => 'center', 'color' => '#555555']),
        ];

        return $design;
    }

    /**
     * @param  array<string, mixed>  $style
     * @return array<string, mixed>
     */
    public static function makeParagraph(string $text, array $style = []): array
    {
        return PrintLayoutPresetKit::paragraph($text, $style);
    }

    /**
     * @return array<string, mixed>
     */
    public static function makeSignatureBlock(string $label = 'Assinatura', string $namePlaceholder = '{{parceiro.nome}}'): array
    {
        return PrintLayoutPresetKit::signatureBlock($label, $namePlaceholder);
    }

    /**
     * @param  array<string, mixed>  $style
     */
    private static function pdvParagraph(string $text, array $style = []): array
    {
        return PrintLayoutPresetKit::paragraph($text, array_merge([
            'fontFamily' => 'Courier New',
            'fontSizePt' => 9,
            'color' => '#111111',
            'lineHeight' => 1.35,
            'spaceAfterPt' => 2,
        ], $style));
    }

    private static function pdvKvRow(string $label, string $value, bool $valueBold = false, float $fontSizePt = 9): array
    {
        return [
            'id' => (string) str()->uuid(),
            'type' => 'kv',
            'label' => $label,
            'value' => $value,
            'labelColor' => '#111111',
            'valueColor' => '#111111',
            'valueBold' => $valueBold,
            'fontFamily' => 'Courier New',
            'fontSizePt' => $fontSizePt,
            'lineHeight' => 1.35,
            'spaceAfterPt' => 0,
        ];
    }

    private static function pdvDivider(): array
    {
        return [
            'id' => (string) str()->uuid(),
            'type' => 'divider',
            'color' => '#999999',
            'thicknessPt' => 1,
            'widthPct' => 100,
            'lineStyle' => 'dashed',
            'spaceBeforePt' => 4,
            'spaceAfterPt' => 4,
        ];
    }

    private static function pdvItemsTable(): array
    {
        $cellStyle = [
            'fontFamily' => 'Courier New',
            'fontSizePt' => 9,
            'color' => '#111111',
            'whiteSpace' => 'pre-line',
        ];

        return [
            'id' => (string) str()->uuid(),
            'type' => 'table',
            'dataSource' => 'items',
            'showHeader' => false,
            'zebra' => false,
            'borders' => false,
            'spaceBeforePt' => 0,
            'spaceAfterPt' => 0,
            'columns' => [
                ['id' => 'c1', 'label' => 'Descrição', 'field' => 'descricao', 'widthPct' => 68, 'align' => 'left', 'format' => 'text', 'visible' => true, 'cellStyle' => $cellStyle],
                ['id' => 'c2', 'label' => 'Total', 'field' => 'total', 'widthPct' => 32, 'align' => 'right', 'format' => 'money', 'visible' => true, 'cellStyle' => $cellStyle],
            ],
            'rows' => [],
            'totals' => ['enabled' => false, 'fields' => []],
        ];
    }

    private static function pdvPagamentosTable(): array
    {
        $cellStyle = [
            'fontFamily' => 'Courier New',
            'fontSizePt' => 9,
            'color' => '#111111',
        ];

        return [
            'id' => (string) str()->uuid(),
            'type' => 'table',
            'dataSource' => 'pagamentos',
            'showHeader' => false,
            'zebra' => false,
            'borders' => false,
            'spaceBeforePt' => 0,
            'spaceAfterPt' => 0,
            'columns' => [
                ['id' => 'c1', 'label' => 'Forma', 'field' => 'forma', 'widthPct' => 55, 'align' => 'left', 'format' => 'text', 'visible' => true, 'cellStyle' => $cellStyle],
                ['id' => 'c2', 'label' => 'Valor', 'field' => 'valor', 'widthPct' => 45, 'align' => 'right', 'format' => 'text', 'visible' => true, 'cellStyle' => $cellStyle],
            ],
            'rows' => [],
            'totals' => ['enabled' => false, 'fields' => []],
        ];
    }
}
