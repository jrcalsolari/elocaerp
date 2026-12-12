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

class GetProductLabelTool implements Tool
{
    use ResolvesProductLabelTool;

    public function __construct(
        private readonly AiAssistantContext $context,
        private readonly ProductLabelService $labels,
    ) {}

    public function description(): Stringable|string
    {
        return 'Carrega um modelo de etiqueta com medidas, grade e design (elementos do canvas). '
            .'No studio, se current_design estiver no contexto, devolve também o canvas não salvo. '
            .'Use antes de alterar layout, mover elementos ou redesenhar.';
    }

    public function handle(Request $request): Stringable|string
    {
        if ($error = $this->checkPermission('settings.product_labels.view')) {
            return $error;
        }

        $label = $this->findLabel($request, $this->context);

        if (! $label instanceof ProductLabel) {
            return $label;
        }

        $payload = $this->labels->serialize($label);
        $live = $this->contextDesign($this->context);

        if ($live !== null) {
            $payload['current_design'] = $live;
            $payload['current_design_is_unsaved'] = true;
        }

        return $this->json($payload);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'label_id' => $schema->string()->description('UUID do modelo. No studio pode omitir — usa o modelo aberto.'),
        ];
    }
}
