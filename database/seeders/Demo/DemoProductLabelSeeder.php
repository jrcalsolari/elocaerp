<?php

namespace Database\Seeders\Demo;

use App\Models\ProductLabel;
use App\Support\ProductLabels\PaperPresets;
use Illuminate\Database\Seeder;

class DemoProductLabelSeeder extends Seeder
{
    public function run(): void
    {
        $models = [
            ['name' => 'Pimaco 6182 — padrão', 'paper_preset' => 'pimaco_6182', 'is_default' => true],
            ['name' => 'A4 genérico 2×5', 'paper_preset' => 'a4_2x5', 'is_default' => false],
            ['name' => 'Térmica 50×30', 'paper_preset' => 'thermal_50x30', 'is_default' => false],
        ];

        foreach ($models as $model) {
            $preset = PaperPresets::get($model['paper_preset']) ?? PaperPresets::get('a4_2x5');

            ProductLabel::query()->firstOrCreate(
                ['name' => $model['name']],
                [
                    'active' => true,
                    'is_default' => $model['is_default'],
                    'paper_preset' => $model['paper_preset'],
                    'design' => PaperPresets::defaultDesign(),
                    'page_width_mm' => $preset['page_width_mm'],
                    'page_height_mm' => $preset['page_height_mm'],
                    'orientation' => $preset['orientation'],
                    'label_width_mm' => $preset['label_width_mm'],
                    'label_height_mm' => $preset['label_height_mm'],
                    'columns' => $preset['columns'],
                    'rows' => $preset['rows'],
                    'gap_x_mm' => $preset['gap_x_mm'],
                    'gap_y_mm' => $preset['gap_y_mm'],
                    'margin_top_mm' => $preset['margin_top_mm'],
                    'margin_right_mm' => $preset['margin_right_mm'],
                    'margin_bottom_mm' => $preset['margin_bottom_mm'],
                    'margin_left_mm' => $preset['margin_left_mm'],
                ],
            );
        }
    }
}
