<?php

namespace App\Ai\Tools\Warehouses;

use App\Ai\Support\WarehouseLookupResolver;
use App\Ai\Tools\Concerns\AuthorizesErpTool;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use Stringable;

class ResolveWarehouseLookupsTool implements Tool
{
    use AuthorizesErpTool;

    public function __construct(
        private readonly WarehouseLookupResolver $lookupResolver,
    ) {}

    public function description(): Stringable|string
    {
        return 'Resolve nomes de filial para branch_id. Se o tenant tem uma única filial ativa, infere automaticamente.';
    }

    public function handle(Request $request): Stringable|string
    {
        if ($error = $this->checkPermission('stock.view')) {
            return $error;
        }

        $lookups = $request->array('lookups');
        $result = $this->lookupResolver->resolveFromToolInput($lookups);

        if ($result['unresolved'] !== []) {
            return $this->json([
                'error' => 'Não foi possível resolver: '.implode('; ', $result['unresolved']),
                'unresolved' => $result['unresolved'],
            ]);
        }

        return $this->json([
            'resolved' => $result['resolved'],
        ]);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'lookups' => $schema->object()->description('Ex: { branch_name: "Matriz" }')->required(),
        ];
    }
}
