<?php

namespace App\Ai\Tools\Services;

use App\Ai\Tools\Concerns\AuthorizesErpTool;
use App\Services\CustomField\CustomFieldService;
use App\Support\Tql\ServiceTqlFields;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use Stringable;

class ProposeServiceListFilterTool implements Tool
{
    use AuthorizesErpTool;

    public function description(): Stringable|string
    {
        return 'Aplica filtro TQL na listagem de serviços da tela. '
            .'Use quando o usuário pedir filtrar/refinar a tabela visível.';
    }

    public function handle(Request $request): Stringable|string
    {
        if ($error = $this->checkPermission('services.view')) {
            return $error;
        }

        $tql = trim((string) $request->string('tql'));

        if ($tql === '') {
            return $this->json(['error' => 'Informe uma expressão TQL.']);
        }

        $fields = app(CustomFieldService::class)->injectTqlFields('product', ServiceTqlFields::definitions());
        $allowedKeys = array_keys($fields);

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
            'tql' => $schema->string()->description('Expressão TQL, ex: status = "active" AND name ~ "manutenção"')->required(),
        ];
    }
}
