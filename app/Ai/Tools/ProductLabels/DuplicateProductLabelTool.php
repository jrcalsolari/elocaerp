<?php

namespace App\Ai\Tools\ProductLabels;

use App\Ai\Support\AiAssistantContext;
use App\Ai\Tools\Concerns\ConfirmsBeforeMutating;
use App\Ai\Tools\ProductLabels\Concerns\ResolvesProductLabelTool;
use App\Models\ProductLabel;
use App\Services\ProductLabels\ProductLabelService;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Contracts\Approvable;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use Stringable;

class DuplicateProductLabelTool implements Approvable, Tool
{
    use ConfirmsBeforeMutating;
    use ResolvesProductLabelTool;

    public function __construct(
        private readonly AiAssistantContext $context,
        private readonly ProductLabelService $labels,
    ) {}

    public function description(): Stringable|string
    {
        return 'Duplica um modelo de etiqueta (medidas + design) com nome novo. Executa.';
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

        $label = $this->findLabel($request, $this->context);

        if (! $label instanceof ProductLabel) {
            return $label;
        }

        $name = trim((string) $request->string('name')) ?: null;
        $copy = $this->labels->duplicate($label, $name);

        return $this->json([
            'success' => true,
            'label' => $this->labels->serialize($copy),
            'source_id' => $label->id,
            'ui_actions' => [
                ['type' => 'reload_list'],
                ['type' => 'open_studio', 'label_id' => $copy->id],
            ],
        ]);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'label_id' => $schema->string()->description('UUID do modelo de origem.'),
            'name' => $schema->string()->description('Nome da cópia. Vazio gera “nome (cópia)”.'),
        ];
    }
}
