<?php

namespace App\Services\ProductLabels;

use Picqer\Barcode\BarcodeGeneratorPNG;
use Picqer\Barcode\BarcodeGeneratorSVG;
use Picqer\Barcode\Exceptions\BarcodeException;

class ProductLabelBarcodeRenderer
{
    /** Mesma razão da pré-visualização HTML (SVG 1.2 × 40). */
    public const SVG_BAR_WIDTH = 1.2;

    public const SVG_HEIGHT = 40;

    public const PNG_BAR_WIDTH = 3;

    public const PNG_HEIGHT = 100;

    public function renderSvg(string $value, string $symbology = 'auto'): string
    {
        $value = trim($value);

        if ($value === '') {
            return '';
        }

        $type = $this->resolveType($value, $symbology);

        try {
            $generator = new BarcodeGeneratorSVG;

            return $generator->getBarcode($value, $type, self::SVG_BAR_WIDTH, self::SVG_HEIGHT);
        } catch (BarcodeException) {
            return '';
        }
    }

    public function renderPng(string $value, string $symbology = 'auto', int $widthFactor = self::PNG_BAR_WIDTH, int $height = self::PNG_HEIGHT): string
    {
        $value = trim($value);

        if ($value === '') {
            return '';
        }

        $type = $this->resolveType($value, $symbology);

        try {
            $generator = new BarcodeGeneratorPNG;

            return $generator->getBarcode($value, $type, $widthFactor, $height);
        } catch (BarcodeException) {
            if ($type === BarcodeGeneratorPNG::TYPE_CODE_128) {
                return '';
            }

            try {
                $generator = new BarcodeGeneratorPNG;

                return $generator->getBarcode($value, BarcodeGeneratorPNG::TYPE_CODE_128, $widthFactor, $height);
            } catch (BarcodeException) {
                return '';
            }
        }
    }

    private function resolveType(string $value, string $symbology): string
    {
        if ($symbology === 'ean13' && preg_match('/^\d{13}$/', $value)) {
            return BarcodeGeneratorPNG::TYPE_EAN_13;
        }

        if ($symbology === 'auto' && preg_match('/^\d{13}$/', $value)) {
            return BarcodeGeneratorPNG::TYPE_EAN_13;
        }

        return BarcodeGeneratorPNG::TYPE_CODE_128;
    }
}
