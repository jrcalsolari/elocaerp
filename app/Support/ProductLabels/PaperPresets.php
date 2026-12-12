<?php

namespace App\Support\ProductLabels;

final class PaperPresets
{
    /**
     * @return array<string, array{
     *     label: string,
     *     page_width_mm: float,
     *     page_height_mm: float,
     *     orientation: string,
     *     label_width_mm: float,
     *     label_height_mm: float,
     *     columns: int,
     *     rows: int,
     *     gap_x_mm: float,
     *     gap_y_mm: float,
     *     margin_top_mm: float,
     *     margin_right_mm: float,
     *     margin_bottom_mm: float,
     *     margin_left_mm: float,
     * }>
     */
    public static function all(): array
    {
        return [
            'pimaco_6182' => [
                'label' => 'Pimaco 6182 (2×5)',
                'page_width_mm' => 210,
                'page_height_mm' => 297,
                'orientation' => 'portrait',
                'label_width_mm' => 99.1,
                'label_height_mm' => 25.4,
                'columns' => 2,
                'rows' => 5,
                'gap_x_mm' => 2.5,
                'gap_y_mm' => 0,
                'margin_top_mm' => 12.7,
                'margin_right_mm' => 4.6,
                'margin_bottom_mm' => 12.7,
                'margin_left_mm' => 4.6,
            ],
            'pimaco_6180' => [
                'label' => 'Pimaco 6180 (3×7)',
                'page_width_mm' => 210,
                'page_height_mm' => 297,
                'orientation' => 'portrait',
                'label_width_mm' => 63.5,
                'label_height_mm' => 25.4,
                'columns' => 3,
                'rows' => 7,
                'gap_x_mm' => 2.5,
                'gap_y_mm' => 0,
                'margin_top_mm' => 12.7,
                'margin_right_mm' => 4.6,
                'margin_bottom_mm' => 12.7,
                'margin_left_mm' => 4.6,
            ],
            'a4_2x5' => [
                'label' => 'A4 genérico 2×5',
                'page_width_mm' => 210,
                'page_height_mm' => 297,
                'orientation' => 'portrait',
                'label_width_mm' => 99,
                'label_height_mm' => 50,
                'columns' => 2,
                'rows' => 5,
                'gap_x_mm' => 4,
                'gap_y_mm' => 4,
                'margin_top_mm' => 10,
                'margin_right_mm' => 10,
                'margin_bottom_mm' => 10,
                'margin_left_mm' => 10,
            ],
            'a4_2x7' => [
                'label' => 'A4 genérico 2×7',
                'page_width_mm' => 210,
                'page_height_mm' => 297,
                'orientation' => 'portrait',
                'label_width_mm' => 99,
                'label_height_mm' => 37,
                'columns' => 2,
                'rows' => 7,
                'gap_x_mm' => 4,
                'gap_y_mm' => 2,
                'margin_top_mm' => 10,
                'margin_right_mm' => 10,
                'margin_bottom_mm' => 10,
                'margin_left_mm' => 10,
            ],
            'thermal_50x30' => [
                'label' => 'Térmica 50×30 mm',
                'page_width_mm' => 50,
                'page_height_mm' => 30,
                'orientation' => 'portrait',
                'label_width_mm' => 50,
                'label_height_mm' => 30,
                'columns' => 1,
                'rows' => 1,
                'gap_x_mm' => 0,
                'gap_y_mm' => 0,
                'margin_top_mm' => 0,
                'margin_right_mm' => 0,
                'margin_bottom_mm' => 0,
                'margin_left_mm' => 0,
            ],
            'thermal_80x40' => [
                'label' => 'Térmica 80×40 mm',
                'page_width_mm' => 80,
                'page_height_mm' => 40,
                'orientation' => 'portrait',
                'label_width_mm' => 80,
                'label_height_mm' => 40,
                'columns' => 1,
                'rows' => 1,
                'gap_x_mm' => 0,
                'gap_y_mm' => 0,
                'margin_top_mm' => 0,
                'margin_right_mm' => 0,
                'margin_bottom_mm' => 0,
                'margin_left_mm' => 0,
            ],
            'thermal_100x50' => [
                'label' => 'Térmica 100×50 mm',
                'page_width_mm' => 100,
                'page_height_mm' => 50,
                'orientation' => 'portrait',
                'label_width_mm' => 100,
                'label_height_mm' => 50,
                'columns' => 1,
                'rows' => 1,
                'gap_x_mm' => 0,
                'gap_y_mm' => 0,
                'margin_top_mm' => 0,
                'margin_right_mm' => 0,
                'margin_bottom_mm' => 0,
                'margin_left_mm' => 0,
            ],
            'custom' => [
                'label' => 'Personalizado',
                'page_width_mm' => 210,
                'page_height_mm' => 297,
                'orientation' => 'portrait',
                'label_width_mm' => 99.1,
                'label_height_mm' => 25.4,
                'columns' => 2,
                'rows' => 5,
                'gap_x_mm' => 2.5,
                'gap_y_mm' => 0,
                'margin_top_mm' => 12.7,
                'margin_right_mm' => 4.6,
                'margin_bottom_mm' => 12.7,
                'margin_left_mm' => 4.6,
            ],
        ];
    }

    public static function get(string $key): ?array
    {
        return self::all()[$key] ?? null;
    }

    /**
     * @return list<string>
     */
    public static function keys(): array
    {
        return array_keys(self::all());
    }

    public static function defaultDesign(): array
    {
        return [
            'version' => 1,
            'elements' => [
                [
                    'id' => 'default-name',
                    'type' => 'text',
                    'x' => 2,
                    'y' => 2,
                    'w' => 60,
                    'h' => 6,
                    'content' => '{{titulo}}',
                    'style' => [
                        'fontSize' => 9,
                        'fontWeight' => '700',
                        'align' => 'left',
                        'color' => '#111827',
                    ],
                ],
                [
                    'id' => 'default-code',
                    'type' => 'text',
                    'x' => 2,
                    'y' => 9,
                    'w' => 40,
                    'h' => 5,
                    'content' => 'Cód: {{codigo}}',
                    'style' => [
                        'fontSize' => 8,
                        'fontWeight' => '400',
                        'align' => 'left',
                        'color' => '#374151',
                    ],
                ],
                [
                    'id' => 'default-price',
                    'type' => 'text',
                    'x' => 2,
                    'y' => 15,
                    'w' => 30,
                    'h' => 5,
                    'content' => '{{preco}}',
                    'style' => [
                        'fontSize' => 10,
                        'fontWeight' => '700',
                        'align' => 'left',
                        'color' => '#111827',
                    ],
                ],
                [
                    'id' => 'default-barcode',
                    'type' => 'barcode',
                    'x' => 2,
                    'y' => 20,
                    'w' => 55,
                    'h' => 12,
                    'content' => '{{codigo}}',
                    'style' => [
                        'symbology' => 'auto',
                        'showText' => true,
                    ],
                ],
            ],
        ];
    }
}
