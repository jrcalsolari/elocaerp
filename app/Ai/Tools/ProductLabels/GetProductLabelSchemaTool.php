<?php

namespace App\Ai\Tools\ProductLabels;

use App\Ai\Catalog\ProductLabelAgentSchema;
use App\Ai\Tools\Concerns\AuthorizesErpTool;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use Stringable;

class GetProductLabelSchemaTool implements Tool
{
    use AuthorizesErpTool;

    public function __construct(
        private readonly ProductLabelAgentSchema $schemaCatalog,
    ) {}

    public function description(): Stringable|string
    {
        return 'Retorna o schema operacional de etiquetas: presets, campos, canvas, placeholders e a seção grade '
            .'(quando calcular a folha vs. quando acatar o tamanho que o usuário pediu). '
            .'Use na primeira mensagem e sempre que for criar ou alterar um modelo.';
    }

    public function handle(Request $request): Stringable|string
    {
        if ($error = $this->checkPermission('settings.product_labels.view')) {
            return $error;
        }

        return $this->json($this->schemaCatalog->build());
    }

    public function schema(JsonSchema $schema): array
    {
        return [];
    }
}
