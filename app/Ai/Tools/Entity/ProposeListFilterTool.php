<?php

namespace App\Ai\Tools\Entity;

use App\Ai\Tools\Entity\Concerns\UsesEntitySpec;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use Stringable;

class ProposeListFilterTool implements Tool
{
    use UsesEntitySpec;

    public function description(): Stringable|string
    {
        return "Aplica um filtro TQL na tabela de {$this->spec->label} que o usuário está vendo. "
            .'Use quando ele pedir para filtrar, mostrar só ou esconder registros da lista.';
    }

    public function handle(Request $request): Stringable|string
    {
        if ($error = $this->checkPermission($this->spec->permissions['view'])) {
            return $error;
        }

        $tql = trim((string) $request->string('tql'));
        $fields = ($this->spec->tqlFields)();

        if ($tql === '') {
            return $this->json(['error' => 'Informe uma expressão TQL.', 'tql_fields' => array_keys($fields)]);
        }

        if (($error = $this->spec->tqlError($tql)) !== null) {
            return $this->json(['error' => "TQL inválido: {$error}", 'tql_fields' => array_keys($fields)]);
        }

        return $this->json([
            'tql' => $tql,
            'ui_actions' => [['type' => 'apply_tql', 'tql' => $tql]],
        ]);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'tql' => $schema->string()->description('Expressão TQL, ex.: active = true AND code ~ "PRD"')->required(),
        ];
    }
}
