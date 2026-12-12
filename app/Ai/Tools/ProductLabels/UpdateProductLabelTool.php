<?php

namespace App\Ai\Tools\ProductLabels;

use App\Ai\Support\AiAssistantContext;
use App\Ai\Tools\Concerns\ConfirmsBeforeMutating;
use App\Ai\Tools\ProductLabels\Concerns\ResolvesProductLabelTool;
use App\Models\ProductLabel;
use App\Services\ProductLabels\ProductLabelService;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Validation\ValidationException;
use Laravel\Ai\Contracts\Approvable;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use Stringable;

class UpdateProductLabelTool implements Approvable, Tool
{
    use ConfirmsBeforeMutating;
    use ResolvesProductLabelTool;

    public function __construct(
        private readonly AiAssistantContext $context,
        private readonly ProductLabelService $labels,
    ) {}

    public function description(): Stringable|string
    {
        return 'Atualiza metadados do modelo (nome, preset, medidas, colunas/linhas, folha, ativo, padrão). '
            .'Executa. Não use para só mexer em elementos do canvas — nesse caso use UpdateProductLabelDesignTool. '
            .'Se o usuário informou o tamanho da folha, grave exatamente esse page_width_mm/page_height_mm. '
            .'Se só mudou colunas/etiqueta sem citar folha, recálcule a folha para o tamanho da grade. '
            .'Mudança de medidas reclampa o design existente.';
    }

    protected function mutationPermission(): string
    {
        return 'settings.product_labels.update';
    }

    public function handle(Request $request): Stringable|string
    {
        if ($error = $this->checkPermission('settings.product_labels.update')) {
            return $error;
        }

        $label = $this->findLabel($request, $this->context);

        if (! $label instanceof ProductLabel) {
            return $label;
        }

        $payload = [];

        foreach ([
            'name', 'paper_preset', 'orientation',
            'page_width_mm', 'page_height_mm', 'label_width_mm', 'label_height_mm',
            'columns', 'rows', 'gap_x_mm', 'gap_y_mm',
            'margin_top_mm', 'margin_right_mm', 'margin_bottom_mm', 'margin_left_mm',
        ] as $field) {
            if ($request->has($field) && (string) $request->string($field) !== '') {
                $payload[$field] = $request[$field];
            }
        }

        if ($request->has('active')) {
            $payload['active'] = $request->boolean('active');
        }

        if ($request->has('is_default')) {
            $payload['is_default'] = $request->boolean('is_default');
        }

        if ($payload === []) {
            return $this->json(['error' => 'Nenhum campo para atualizar.']);
        }

        try {
            $label = $this->labels->update($label, $payload);
            $this->labels->replaceDesign($label, is_array($label->design) ? $label->design : []);
            $label = $label->fresh();
        } catch (ValidationException $exception) {
            return $this->json([
                'error' => 'Validação falhou.',
                'details' => $exception->errors(),
            ]);
        }

        return $this->json([
            'success' => true,
            'label' => $this->labels->serialize($label),
            'sheet' => [
                'columns' => (int) $label->columns,
                'rows' => (int) $label->rows,
                'page_mm' => [(float) $label->page_width_mm, (float) $label->page_height_mm],
                'label_mm' => [(float) $label->label_width_mm, (float) $label->label_height_mm],
                'cells_per_page' => $label->cellsPerPage(),
            ],
            'ui_actions' => [
                ['type' => 'reload_list'],
                ['type' => 'reload_studio', 'label_id' => $label->id],
                ['type' => 'apply_design', 'label_id' => $label->id, 'design' => $label->design],
            ],
        ]);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'label_id' => $schema->string()->description('UUID do modelo. No studio pode omitir.'),
            'name' => $schema->string(),
            'paper_preset' => $schema->string(),
            'active' => $schema->boolean(),
            'is_default' => $schema->boolean(),
            'label_width_mm' => $schema->number(),
            'label_height_mm' => $schema->number(),
            'columns' => $schema->integer(),
            'rows' => $schema->integer(),
            'page_width_mm' => $schema->number(),
            'page_height_mm' => $schema->number(),
            'orientation' => $schema->string(),
            'gap_x_mm' => $schema->number(),
            'gap_y_mm' => $schema->number(),
            'margin_top_mm' => $schema->number(),
            'margin_right_mm' => $schema->number(),
            'margin_bottom_mm' => $schema->number(),
            'margin_left_mm' => $schema->number(),
        ];
    }
}
