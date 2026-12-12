<?php

namespace App\Support\PrintLayouts;

final class PrintLayoutStyleMap
{
    /** @var list<string> */
    public const FONT_WHITELIST = [
        'Arial',
        'Times New Roman',
        'Courier New',
        'Georgia',
        'Calibri',
        'Verdana',
    ];

    public static function normalizeFont(?string $font): string
    {
        if ($font === null || $font === '') {
            return 'Arial';
        }

        foreach (self::FONT_WHITELIST as $allowed) {
            if (strcasecmp($allowed, $font) === 0) {
                return $allowed;
            }
        }

        return 'Arial';
    }

    /**
     * @return array<string, array{label: string, widthMm: float, heightMm: float}>
     */
    public static function paperPresets(): array
    {
        return [
            'a4' => ['label' => 'A4', 'widthMm' => 210, 'heightMm' => 297],
            'a5' => ['label' => 'A5', 'widthMm' => 148, 'heightMm' => 210],
            'letter' => ['label' => 'Carta', 'widthMm' => 216, 'heightMm' => 279],
            'oficio' => ['label' => 'Ofício', 'widthMm' => 216, 'heightMm' => 330],
            'thermal_80' => ['label' => 'Térmica 80 mm', 'widthMm' => 80, 'heightMm' => 297],
            'custom' => ['label' => 'Personalizado', 'widthMm' => 210, 'heightMm' => 297],
        ];
    }
}
