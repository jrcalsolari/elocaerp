<?php

namespace App\Ai\Catalog;

use App\Support\ProductLabels\PaperPresets;
use App\Support\ProductLabels\ProductLabelDesignMutator;
use App\Support\ProductLabels\ProductLabelFieldCatalog;

class ProductLabelAgentSchema
{
    /**
     * @return array<string, mixed>
     */
    public function build(): array
    {
        return [
            'modelo' => [
                'tabela' => 'product_labels',
                'campos' => [
                    'name' => 'Nome único do modelo',
                    'paper_preset' => 'Preset de papel ou custom',
                    'active' => 'Se o modelo pode ser usado na impressão',
                    'is_default' => 'Modelo padrão do tenant',
                    'label_width_mm / label_height_mm' => 'Tamanho de uma etiqueta',
                    'columns / rows' => 'Grade na folha',
                    'page_width_mm / page_height_mm / orientation' => 'Folha',
                    'gap_*_mm / margin_*_mm' => 'Espaçamento da grade',
                    'design' => 'JSON do canvas (version + elements)',
                ],
            ],
            'presets' => collect(PaperPresets::all())
                ->map(fn (array $preset, string $key) => [
                    'key' => $key,
                    ...$preset,
                ])
                ->values()
                ->all(),
            'design' => [
                'version' => 1,
                'element_types' => ProductLabelDesignMutator::ELEMENT_TYPES,
                'element' => [
                    'id' => 'string único',
                    'type' => 'text | barcode | qr | image | shape',
                    'x,y,w,h' => 'milímetros dentro da etiqueta',
                    'content' => 'texto livre e/ou tokens {{caminho}}',
                    'style' => [
                        'text' => ['fontSize', 'fontWeight', 'align', 'color'],
                        'barcode' => ['symbology' => 'auto|code128|ean13', 'showText'],
                        'image' => ['fit' => 'contain|cover'],
                        'shape' => ['shape' => 'line|rect'],
                    ],
                ],
                'operations' => [
                    ['op' => 'replace', 'design' => '{version,elements}'],
                    ['op' => 'replace_elements', 'elements' => '[]'],
                    ['op' => 'add_element', 'element' => '{type,x,y,w,h,content,style}'],
                    ['op' => 'update_element', 'id' => '...', 'patch' => '{...}'],
                    ['op' => 'delete_element', 'id' => '...'],
                ],
            ],
            'grade' => [
                'regra' => 'Você monta a geometria. O backend NÃO recalcula a folha. '
                    .'Omitir page_* grava o default do banco (A4 210×297) e a grade some. '
                    .'columns/rows = células na folha, não o desenho interno da etiqueta.',
                'se_usuario_informou_folha' => 'Use exatamente o page_width_mm/page_height_mm pedido. '
                    .'Não substitua por A4 nem por outro formato. Encaixe columns/rows nessa folha.',
                'se_usuario_nao_informou_folha' => 'Folha = tamanho da grade. '
                    .'page_width_mm = columns×label_width_mm + (columns-1)×gap_x_mm + margin_left_mm + margin_right_mm. '
                    .'page_height_mm = rows×label_height_mm + (rows-1)×gap_y_mm + margin_top_mm + margin_bottom_mm. '
                    .'Sem pedido de espaço: gap e margens = 0.',
                'exemplo_duas_colunas_5x3_5_sem_folha' => [
                    'pedido' => 'duas colunas 5×3,5 com descrição, código e código de barras',
                    'paper_preset' => 'custom',
                    'label_width_mm' => 50,
                    'label_height_mm' => 35,
                    'columns' => 2,
                    'rows' => 1,
                    'page_width_mm' => 100,
                    'page_height_mm' => 35,
                    'gap_x_mm' => 0,
                    'gap_y_mm' => 0,
                    'margin_top_mm' => 0,
                    'margin_right_mm' => 0,
                    'margin_bottom_mm' => 0,
                    'margin_left_mm' => 0,
                    'orientation' => 'landscape',
                    'nao_usar' => ['thermal_*', 'A4 210×297', 'omitir page_*'],
                ],
                'exemplo_usuario_pediu_a4' => [
                    'pedido' => 'duas colunas 5×3,5 em A4',
                    'page_width_mm' => 210,
                    'page_height_mm' => 297,
                    'label_width_mm' => 50,
                    'label_height_mm' => 35,
                    'columns' => 2,
                ],
            ],
            'placeholders' => [
                'formato' => '{{caminho}}',
                'preferir_catalogo' => true,
                'aliases_legado' => [
                    '{{titulo}}' => '{{produto.nome}}',
                    '{{codigo}}' => '{{produto.sku}}',
                    '{{preco}}' => '{{produto.preco}}',
                ],
                'product' => ProductLabelFieldCatalog::forSourceType('product'),
                'asset' => ProductLabelFieldCatalog::forSourceType('asset'),
            ],
        ];
    }
}
