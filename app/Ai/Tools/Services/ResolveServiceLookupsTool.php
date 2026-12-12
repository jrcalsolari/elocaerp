<?php

namespace App\Ai\Tools\Services;

use App\Ai\Support\ServiceLookupResolver;
use App\Ai\Tools\Concerns\AuthorizesErpTool;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use Stringable;

class ResolveServiceLookupsTool implements Tool
{
    use AuthorizesErpTool;

    public function __construct(
        private readonly ServiceLookupResolver $resolver,
    ) {}

    public function description(): Stringable|string
    {
        return 'Resolve category_name → category_id, service_code/service_activity → service_activity_id e valida unit. '
            .'Retorna payload pronto ou lista unresolved.';
    }

    public function handle(Request $request): Stringable|string
    {
        if ($error = $this->checkPermission('services.view')) {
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
            'payload' => $schema->object()->description('Payload parcial com category_name, service_code, unit…')->required(),
        ];
    }
}
