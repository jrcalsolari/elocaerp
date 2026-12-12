<?php

namespace App\Ai\Tools\ProductLabels;

use App\Ai\Tools\Concerns\AuthorizesErpTool;
use App\Ai\Tools\Concerns\ConfirmsBeforeMutating;
use App\Services\ProductLabels\ProductLabelService;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Validation\ValidationException;
use Laravel\Ai\Contracts\Approvable;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use Stringable;

class CreateProductLabelTool implements Approvable, Tool
{
    use AuthorizesErpTool;
    use ConfirmsBeforeMutating;

    public function __construct(
        private readonly ProductLabelService $labels,
    ) {}

    public function description(): Stringable|string
    {
        return 'Cria um modelo de etiqueta e persiste (sem confirmação humana). '
            .'Envie SEMPRE page_width_mm, page_height_mm, label_width_mm, label_height_mm, columns, rows, gaps e margens — '
            .'omitir page_* grava A4 210×297. '
            .'Se o usuário informou o tamanho da folha, use exatamente esse page_*. '
            .'Se informou só colunas + tamanho da etiqueta (ex.: duas colunas 5×3,5 cm): paper_preset=custom, '
            .'label 50×35, columns=2, rows=1, folha 100×35, gaps e margens 0. Não use térmica 1 coluna nem A4 nesse caso. '
            .'Opcional: design_json. Sem design, aplica o layout inicial. '
            .'Retorna ui_actions (reload_list, open_studio com show_sheet se columns>1).';
    }

    protected function mutationPermission(): string
    {
        return 'settings.product_labels.create';
    }

    public function handle(Request $request): Stringable|string
    {
        if ($error = $this->checkPermission('settings.product_labels.create')) {
            return $error;
        }

        $payload = [
            'name' => trim((string) $request->string('name')),
            'paper_preset' => trim((string) $request->string('paper_preset')) ?: 'a4_2x5',
            'active' => $request->has('active') ? $request->boolean('active') : true,
            'is_default' => $request->boolean('is_default'),
        ];

        foreach ([
            'page_width_mm', 'page_height_mm', 'orientation',
            'label_width_mm', 'label_height_mm', 'columns', 'rows',
            'gap_x_mm', 'gap_y_mm',
            'margin_top_mm', 'margin_right_mm', 'margin_bottom_mm', 'margin_left_mm',
        ] as $field) {
            if ($request->has($field) && (string) $request->string($field) !== '') {
                $payload[$field] = $request[$field];
            }
        }

        $designJson = trim((string) $request->string('design_json'));

        if ($designJson !== '') {
            $design = json_decode($designJson, true);

            if (! is_array($design)) {
                return $this->json(['error' => 'design_json inválido.']);
            }

            $payload['design'] = $design;
        }

        try {
            $label = $this->labels->create($payload);
        } catch (ValidationException $exception) {
            return $this->json([
                'error' => 'Validação falhou.',
                'details' => $exception->errors(),
            ]);
        }

        $serialized = $this->labels->serialize($label);
        $openStudio = ['type' => 'open_studio', 'label_id' => $label->id];

        if ((int) $label->columns > 1) {
            $openStudio['show_sheet'] = true;
        }

        return $this->json([
            'success' => true,
            'label' => $serialized,
            'sheet' => [
                'columns' => (int) $label->columns,
                'rows' => (int) $label->rows,
                'page_mm' => [(float) $label->page_width_mm, (float) $label->page_height_mm],
                'label_mm' => [(float) $label->label_width_mm, (float) $label->label_height_mm],
                'cells_per_page' => $label->cellsPerPage(),
            ],
            'ui_actions' => [
                ['type' => 'reload_list'],
                $openStudio,
            ],
        ]);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'name' => $schema->string()->required()->description('Nome único do modelo.'),
            'paper_preset' => $schema->string()->required()->description('Chave do preset (pimaco_6182, thermal_50x30, custom, …).'),
            'active' => $schema->boolean()->description('Padrão true.'),
            'is_default' => $schema->boolean()->description('Se true, vira o modelo padrão.'),
            'label_width_mm' => $schema->number()->description('Largura da etiqueta. Obrigatório em custom.'),
            'label_height_mm' => $schema->number()->description('Altura da etiqueta. Obrigatório em custom.'),
            'columns' => $schema->integer()->description('Colunas na folha.'),
            'rows' => $schema->integer()->description('Linhas na folha.'),
            'page_width_mm' => $schema->number()->description('Largura da folha em mm. Obrigatório em custom. Se o usuário pediu a folha, use exatamente esse valor; senão, columns×label_width.'),
            'page_height_mm' => $schema->number()->description('Altura da folha em mm. Obrigatório em custom. Se o usuário pediu a folha, use exatamente esse valor; senão, rows×label_height.'),
            'orientation' => $schema->string()->description('portrait ou landscape.'),
            'gap_x_mm' => $schema->number(),
            'gap_y_mm' => $schema->number(),
            'margin_top_mm' => $schema->number(),
            'margin_right_mm' => $schema->number(),
            'margin_bottom_mm' => $schema->number(),
            'margin_left_mm' => $schema->number(),
            'design_json' => $schema->string()->description('JSON do design {version,elements}. Vazio usa o inicial padrão.'),
        ];
    }
}
