<?php

namespace App\Ai\Tools\ProductLabels;

use App\Ai\Support\AiAssistantContext;
use App\Ai\Tools\ProductLabels\Concerns\ResolvesProductLabelTool;
use App\Models\ProductLabel;
use App\Services\ProductLabels\ProductLabelService;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use Stringable;

class DeleteProductLabelTool implements Tool
{
    use ResolvesProductLabelTool;

    public function __construct(
        private readonly AiAssistantContext $context,
        private readonly ProductLabelService $labels,
    ) {}

    public function description(): Stringable|string
    {
        return 'Exclui um modelo de etiqueta. Execute quando o usuário pedir para apagar. '
            .'Não use para limpar o canvas — nesse caso delete_element ou replace_elements.';
    }

    public function handle(Request $request): Stringable|string
    {
        if ($error = $this->checkPermission('settings.product_labels.delete')) {
            return $error;
        }

        $label = $this->findLabel($request, $this->context);

        if (! $label instanceof ProductLabel) {
            return $label;
        }

        $id = $label->id;
        $name = $label->name;
        $this->labels->delete($label);

        return $this->json([
            'success' => true,
            'deleted_id' => $id,
            'name' => $name,
            'ui_actions' => [
                ['type' => 'reload_list'],
                ['type' => 'close_studio', 'label_id' => $id],
            ],
        ]);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'label_id' => $schema->string()->required()->description('UUID do modelo a excluir.'),
        ];
    }
}
