<?php

declare(strict_types=1);

namespace App\Construtor\Tools;

use App\Ai\Tools\Concerns\AuthorizesErpTool;
use App\Construtor\Api\ApiDocumentationCatalog;
use App\Construtor\Schema\ExtTableApiCatalog;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use Stringable;

class SearchApiCatalogTool implements Tool
{
    use AuthorizesErpTool;

    public function __construct(
        private readonly ApiDocumentationCatalog $catalog,
        private readonly ExtTableApiCatalog $extCatalog,
    ) {}

    public function description(): Stringable|string
    {
        return 'Busca endpoints /api/v1 do ERP (e tabelas ext_*) por palavra-chave. '
            .'Use antes de InspectApiEndpointTool / SampleApiEndpointTool quando não souber o path exato '
            .'(ex.: "caixa", "receber", "parceiro", "estoque").';
    }

    public function handle(Request $request): Stringable|string
    {
        if ($error = $this->checkPermission('construtor.use')) {
            return $error;
        }

        $query = mb_strtolower(trim((string) $request->string('q')));
        $limit = min(30, max(1, (int) $request->integer('limit', 15)));

        if ($query === '') {
            return $this->json([
                'error' => 'Informe q com a intenção (ex.: cash-flow, receivable, partners).',
            ]);
        }

        $tokens = preg_split('/\s+/u', $query) ?: [];

        $matches = [];

        foreach ($this->catalog->endpoints() as $endpoint) {
            $haystack = mb_strtolower(implode(' ', [
                $endpoint['method'] ?? '',
                $endpoint['path'] ?? '',
                $endpoint['summary'] ?? '',
                implode(' ', $endpoint['tags'] ?? []),
                implode(' ', array_column($endpoint['parameters'] ?? [], 'name')),
            ]));

            $score = 0;
            foreach ($tokens as $token) {
                if ($token !== '' && str_contains($haystack, $token)) {
                    $score++;
                }
            }

            if ($score === 0) {
                continue;
            }

            $matches[] = [
                'score' => $score,
                'method' => $endpoint['method'],
                'path' => $endpoint['path'],
                'summary' => $endpoint['summary'] ?? '',
                'query_params' => collect($endpoint['parameters'] ?? [])
                    ->filter(fn (array $param) => ($param['in'] ?? '') === 'query')
                    ->pluck('name')
                    ->values()
                    ->all(),
            ];
        }

        foreach ($this->extCatalog->compactLines() as $line) {
            if (! str_contains(mb_strtolower($line), $query) && ! $this->lineMatchesTokens($line, $tokens)) {
                continue;
            }

            if (preg_match('/^(GET|POST|PUT|PATCH|DELETE)\s+(\S+)/', $line, $m) !== 1) {
                continue;
            }

            $matches[] = [
                'score' => 1,
                'method' => $m[1],
                'path' => $m[2],
                'summary' => 'Tabela extensão do Construtor',
                'query_params' => ['q', 'per_page'],
            ];
        }

        usort($matches, fn (array $left, array $right) => $right['score'] <=> $left['score']);

        return $this->json([
            'q' => $query,
            'count' => min($limit, count($matches)),
            'endpoints' => array_slice($matches, 0, $limit),
            'next' => 'Chame InspectApiEndpointTool e SampleApiEndpointTool no path escolhido antes de gerar o TSX.',
        ]);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'q' => $schema->string()->required(),
            'limit' => $schema->integer()->description('Máximo de resultados (1–30).')->required(false),
        ];
    }

    /**
     * @param  list<string>  $tokens
     */
    private function lineMatchesTokens(string $line, array $tokens): bool
    {
        $haystack = mb_strtolower($line);

        foreach ($tokens as $token) {
            if ($token !== '' && str_contains($haystack, $token)) {
                return true;
            }
        }

        return false;
    }
}
