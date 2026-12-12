<?php

namespace App\Ai\Tools\Products;

use App\Ai\Support\ProductLookupResolver;
use App\Ai\Tools\Concerns\AuthorizesErpTool;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use Stringable;

class ResolveProductLookupsTool implements Tool
{
    use AuthorizesErpTool;

    public function __construct(
        private readonly ProductLookupResolver $resolver,
    ) {}

    public function description(): Stringable|string
    {
        return 'Resolve category_name → category_id, ncm_code → ncm_id e valida unit/sale_unit. '
            .'Retorna payload pronto ou lista unresolved.';
    }

    public function handle(Request $request): Stringable|string
    {
        if ($error = $this->checkPermission('products.view')) {
            return $error;
        }

        $payload = $request->array('payload');
        $resolved = $this->resolver->resolve($payload);

        if ($resolved['unresolved'] !== []) {
            return $this->json([
                'error' => 'Não foi possível resolver: '.implode('; ', $resolved['unresolved']),
                'unresolved' => $resolved['unresolved'],
            ]);
        }

        return $this->json([
            'success' => true,
            'payload' => $resolved['payload'],
        ]);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'payload' => $schema->object()->description('Payload parcial com category_name, ncm_code, unit…')->required(),
        ];
    }
}
