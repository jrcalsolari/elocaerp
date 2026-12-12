<?php

declare(strict_types=1);

namespace App\Construtor\Tools;

use App\Ai\Tools\Concerns\AuthorizesErpTool;
use App\Construtor\Api\ApiDocumentationCatalog;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use Stringable;

class InspectApiEndpointTool implements Tool
{
    use AuthorizesErpTool;

    public function __construct(
        private readonly ApiDocumentationCatalog $catalog,
    ) {}

    public function description(): Stringable|string
    {
        return 'Detalha um endpoint /api/v1 do catálogo (method, path, query params, body). '
            .'Use depois de SearchApiCatalogTool e antes de SampleApiEndpointTool / gerar o TSX. '
            .'Não invente campos: o que não estiver aqui deve ser confirmado com SampleApiEndpointTool.';
    }

    public function handle(Request $request): Stringable|string
    {
        if ($error = $this->checkPermission('construtor.use')) {
            return $error;
        }

        $method = strtoupper(trim((string) $request->string('method', 'GET')));
        $path = trim((string) $request->string('path'));

        if ($path === '') {
            return $this->json(['error' => 'Informe path (ex.: /api/v1/cash-flow).']);
        }

        $endpoint = $this->catalog->find($method, $path);

        if ($endpoint === null) {
            return $this->json([
                'error' => 'Endpoint não encontrado no catálogo permitido.',
                'method' => $method,
                'path' => $this->catalog->normalizePath($path),
                'hint' => 'Use SearchApiCatalogTool ou schemaOperationsJson para criar ext_*.',
            ]);
        }

        return $this->json([
            'endpoint' => $endpoint,
            'next' => 'Chame SampleApiEndpointTool (GET) para ver campos reais da resposta antes de montar Metric/Chart.',
        ]);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'method' => $schema->string()->description('GET, POST, PATCH, PUT ou DELETE.')->required(),
            'path' => $schema->string()->description('Path absoluto, ex.: /api/v1/financial-titles.')->required(),
        ];
    }
}
