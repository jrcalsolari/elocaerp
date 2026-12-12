<?php

namespace App\Construtor\Api;

use App\Construtor\Catalog\ComponentCatalog;
use App\Construtor\Schema\ExtTableApiCatalog;
use App\Models\ConstrutorConnection;

class ApiContextBuilder
{
    public function __construct(
        private readonly ApiDocumentationCatalog $catalog,
        private readonly ExtTableApiCatalog $extCatalog,
    ) {}

    /**
     * @return array{context: array<string, mixed>}
     */
    public function build(): array
    {
        $apiContext = $this->catalog->toAiContext();
        $extLines = $this->extCatalog->compactLines();
        $endpointsCompact = array_merge(
            $apiContext['endpointsCompact'] ?? [],
            $extLines,
        );

        return [
            'context' => array_merge(
                $apiContext,
                [
                    'endpointCount' => count($endpointsCompact),
                    'endpointsCompact' => $endpointsCompact,
                    'extTablesNote' => $extLines !== []
                        ? 'Tabelas extensão do construtor de telas (ext_*) — CRUD em /api/v1/ext/{slug}'
                        : 'Cadastros extras do tenant: crie tabelas ext_* via schemaOperationsJson quando o pedido exigir persistência própria.',
                    'domainGuide' => ApiDomainGuide::toPrompt(),
                    'componentCatalog' => ComponentCatalog::toPrompt(),
                    'externalConnections' => $this->externalConnections(),
                ],
            ),
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function externalConnections(): array
    {
        if (! tenancy()->initialized) {
            return [];
        }

        try {
            $connections = ConstrutorConnection::query()
                ->where('is_active', true)
                ->orderBy('name')
                ->get();
        } catch (\Throwable) {
            return [];
        }

        return $connections
            ->map(fn (ConstrutorConnection $connection) => [
                'id' => $connection->id,
                'name' => $connection->name,
                'description' => $connection->description,
                'baseUrl' => $connection->base_url,
                'operations' => $connection->allowed_operations ?? [],
                'proxyPath' => '/api/v1/construtor/connections/'.$connection->id.'/proxy',
                'usage' => 'requestApi({ method: "GET", path: "/api/v1/construtor/connections/{id}/proxy", query: { path: "/posts" } })',
            ])
            ->values()
            ->all();
    }
}
