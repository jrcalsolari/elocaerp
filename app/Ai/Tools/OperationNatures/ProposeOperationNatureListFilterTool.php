<?php

namespace App\Ai\Tools\OperationNatures;

use App\Ai\Tools\Concerns\AuthorizesErpTool;
use App\Support\Tql\OperationNatureTqlFields;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use Stringable;

class ProposeOperationNatureListFilterTool implements Tool
{
    use AuthorizesErpTool;

    public function description(): Stringable|string
    {
        return 'Aplica filtro TQL na listagem de naturezas de operação da tela.';
    }

    public function handle(Request $request): Stringable|string
    {
        if ($error = $this->checkPermission('fiscal.operation_natures.view')) {
            return $error;
        }

        $tql = trim((string) $request->string('tql'));

        if ($tql === '') {
            return $this->json(['error' => 'Informe uma expressão TQL.']);
        }

        $allowedKeys = array_keys(OperationNatureTqlFields::definitions());

        foreach (preg_split('/\s+AND\s+/i', $tql) as $clause) {
            if (! preg_match('/^([a-zA-Z0-9_]+)\s+/', trim($clause), $matches)) {
                continue;
            }

            $field = $matches[1];

            if (! in_array($field, $allowedKeys, true)) {
                return $this->json([
                    'error' => "Campo TQL inválido: {$field}",
                    'allowed_fields' => $allowedKeys,
                ]);
            }
        }

        return $this->json([
            'tql' => $tql,
            'ui_actions' => [
                ['type' => 'apply_tql', 'tql' => $tql],
            ],
        ]);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'tql' => $schema->string()->description('Expressão TQL')->required(),
        ];
    }
}
