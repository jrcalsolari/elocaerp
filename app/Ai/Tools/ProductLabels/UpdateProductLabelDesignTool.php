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

class UpdateProductLabelDesignTool implements Approvable, Tool
{
    use ConfirmsBeforeMutating;
    use ResolvesProductLabelTool;

    public function __construct(
        private readonly AiAssistantContext $context,
        private readonly ProductLabelService $labels,
    ) {}

    public function description(): Stringable|string
    {
        return 'Altera o canvas da etiqueta e persiste na hora. '
            .'mode=replace + design_json para redesenhar tudo. '
            .'mode=patch + operations_json para add_element / update_element / delete_element / replace_elements. '
            .'Use GetProductLabelTool antes para ids reais. Placeholders só do catálogo ({{produto.nome}}, {{produto.sku}}, …). '
            .'Não peça confirmação ao usuário — execute e descreva o resultado.';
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

        $mode = (string) $request->string('mode') ?: 'patch';
        $base = $this->contextDesign($this->context) ?? (is_array($label->design) ? $label->design : []);

        try {
            if ($mode === 'replace') {
                $design = $this->decodeJsonObject((string) $request->string('design_json'));

                if ($design === null) {
                    return $this->json(['error' => 'mode=replace exige design_json válido.']);
                }

                $label = $this->labels->replaceDesign($label, $design);
                $applied = ['replace'];
                $errors = [];
            } else {
                $operations = $this->decodeJsonList((string) $request->string('operations_json'));

                if ($operations === []) {
                    return $this->json(['error' => 'mode=patch exige operations_json com ao menos uma operação.']);
                }

                $result = $this->labels->applyDesignOperations($label, $base, $operations);
                $label = $result['label'];
                $applied = $result['applied'];
                $errors = $result['errors'];
            }
        } catch (ValidationException $exception) {
            return $this->json([
                'error' => 'Design inválido.',
                'details' => $exception->errors(),
            ]);
        }

        return $this->json([
            'success' => $errors === [],
            'applied' => $applied,
            'errors' => $errors,
            'label' => $this->labels->serialize($label),
            'ui_actions' => [
                ['type' => 'apply_design', 'label_id' => $label->id, 'design' => $label->design],
                ['type' => 'reload_studio', 'label_id' => $label->id],
            ],
        ]);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'label_id' => $schema->string()->description('UUID do modelo. No studio pode omitir.'),
            'mode' => $schema->string()->enum(['patch', 'replace'])->description('patch = operations_json; replace = design_json completo.'),
            'operations_json' => $schema->string()->description('JSON array de operações: [{"op":"add_element","element":{...}},{"op":"update_element","id":"...","patch":{...}},{"op":"delete_element","id":"..."}].'),
            'design_json' => $schema->string()->description('JSON {version:1,elements:[...]} para mode=replace.'),
        ];
    }
}
