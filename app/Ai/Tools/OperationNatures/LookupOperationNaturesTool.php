<?php

namespace App\Ai\Tools\OperationNatures;

use App\Ai\Tools\Concerns\AuthorizesErpTool;
use App\Models\OperationNature;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use Stringable;

class LookupOperationNaturesTool implements Tool
{
    use AuthorizesErpTool;

    public function description(): Stringable|string
    {
        return 'Busca naturezas de operação por nome, padrão, direção ou CFOP. '
            .'Retorna { count, operation_natures[] com id, name, pattern, direction }.';
    }

    public function handle(Request $request): Stringable|string
    {
        if ($error = $this->checkPermission('fiscal.operation_natures.view')) {
            return $error;
        }

        $search = trim((string) $request->string('search'));

        if ($search === '') {
            return $this->json(['error' => 'Informe um termo de busca.']);
        }

        $natures = OperationNature::query()
            ->search($search)
            ->orderBy('name')
            ->limit(10)
            ->get(['id', 'name', 'pattern', 'direction', 'cfop_internal', 'cfop_interstate', 'active']);

        return $this->json([
            'count' => $natures->count(),
            'operation_natures' => $natures->map(fn (OperationNature $nature) => [
                'id' => $nature->id,
                'name' => $nature->name,
                'pattern' => $nature->pattern,
                'direction' => $nature->direction,
                'cfop_internal' => $nature->cfop_internal,
                'cfop_interstate' => $nature->cfop_interstate,
                'active' => (bool) $nature->active,
            ])->all(),
        ]);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'search' => $schema->string()->description('Nome, padrão, direção ou CFOP')->required(),
        ];
    }
}
