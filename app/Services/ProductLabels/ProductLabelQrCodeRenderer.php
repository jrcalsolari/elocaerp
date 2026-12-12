<?php

namespace App\Services\ProductLabels;

use chillerlan\QRCode\Output\QRGdImagePNG;
use chillerlan\QRCode\QRCode;
use chillerlan\QRCode\QROptions;
use Throwable;

class ProductLabelQrCodeRenderer
{
    public function renderSvg(string $value): string
    {
        $value = trim($value);

        if ($value === '') {
            return '';
        }

        try {
            $options = new QROptions([
                'outputBase64' => false,
                'svgAddXmlHeader' => false,
                'scale' => 3,
                'addQuietzone' => true,
            ]);

            return (string) (new QRCode($options))->render($value);
        } catch (Throwable) {
            return '';
        }
    }

    public function renderPng(string $value): string
    {
        $value = trim($value);

        if ($value === '') {
            return '';
        }

        try {
            $options = new QROptions([
                'outputInterface' => QRGdImagePNG::class,
                'outputBase64' => false,
                'scale' => 4,
                'addQuietzone' => true,
            ]);

            return (string) (new QRCode($options))->render($value);
        } catch (Throwable) {
            return '';
        }
    }
}
