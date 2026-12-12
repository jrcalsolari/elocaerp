<?php

declare(strict_types=1);

namespace App\Construtor\Tools;

use App\Ai\Tools\Concerns\AuthorizesErpTool;
use App\Construtor\Api\ApiDocumentationCatalog;
use Illuminate\Contracts\Http\Kernel as HttpKernel;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Http\Request as HttpRequest;
use Illuminate\Support\Facades\Auth;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use Stringable;

class SampleApiEndpointTool implements Tool
{
    use AuthorizesErpTool;

    public function __construct(
        private readonly ApiDocumentationCatalog $catalog,
    ) {}

    public function description(): Stringable|string
    {
        return 'Amostra uma resposta GET real de /api/v1 (shape dos campos, tipos, datas candidatas, contagem). '
            .'Obrigatório antes de gerar dashboards/gráficos: descubra nomes reais (ex.: entry_date vs date), '
            .'se amount vem string/number e se o filtro from/to devolve registros. '
            .'Nunca hardcode ano nem invente campos — use esta tool. Apenas GET.';
    }

    public function handle(Request $request): Stringable|string
    {
        if ($error = $this->checkPermission('construtor.use')) {
            return $error;
        }

        $method = strtoupper(trim((string) $request->string('method', 'GET')));
        $path = trim((string) $request->string('path'));
        /** @var array<string, mixed> $query */
        $queryRaw = $request->array('query');
        $query = is_array($queryRaw) ? $queryRaw : [];

        if ($method !== 'GET') {
            return $this->json([
                'error' => 'SampleApiEndpointTool só permite GET (somente leitura).',
            ]);
        }

        if ($path === '') {
            return $this->json(['error' => 'Informe path (ex.: /api/v1/cash-flow).']);
        }

        $normalizedPath = $this->catalog->normalizePath($path);

        if (! $this->catalog->isAllowedPath($normalizedPath)) {
            return $this->json([
                'error' => 'Path fora do prefixo permitido do Construtor.',
                'path' => $normalizedPath,
            ]);
        }

        if ($this->catalog->find('GET', $normalizedPath) === null
            && ! str_starts_with($normalizedPath, '/api/v1/ext/')) {
            return $this->json([
                'error' => 'Endpoint GET não está no catálogo. Confirme com SearchApiCatalogTool.',
                'path' => $normalizedPath,
            ]);
        }

        if (! array_key_exists('per_page', $query)) {
            $query['per_page'] = 5;
        } else {
            $query['per_page'] = min(20, max(1, (int) $query['per_page']));
        }

        $user = Auth::user();
        if ($user === null) {
            return $this->json(['error' => 'Usuário não autenticado.']);
        }

        $newAccessToken = $user->createSanctumToken('construtor-api-sample', ['api']);
        $plainTextToken = $newAccessToken->plainTextToken;
        $kernel = app(HttpKernel::class);
        $httpRequest = null;
        $response = null;

        try {
            $httpRequest = HttpRequest::create($normalizedPath, 'GET', $query, [], [], [
                'HTTP_ACCEPT' => 'application/json',
                'HTTP_AUTHORIZATION' => 'Bearer '.$plainTextToken,
                'HTTP_X_REQUESTED_WITH' => 'XMLHttpRequest',
            ]);

            $response = $kernel->handle($httpRequest);
        } catch (\Throwable $exception) {
            return $this->json([
                'error' => 'Falha ao amostrar endpoint.',
                'message' => $exception->getMessage(),
                'path' => $normalizedPath,
                'query' => $query,
            ]);
        } finally {
            if ($httpRequest !== null && $response !== null) {
                $kernel->terminate($httpRequest, $response);
            }
            $newAccessToken->accessToken?->delete();
        }

        $status = $response->getStatusCode();
        $raw = $response->getContent();
        $decoded = json_decode(is_string($raw) ? $raw : '', true);

        if (! is_array($decoded)) {
            return $this->json([
                'error' => 'Resposta não-JSON.',
                'status' => $status,
                'path' => $normalizedPath,
                'body_preview' => mb_substr(is_string($raw) ? $raw : '', 0, 400),
            ]);
        }

        $rows = $this->extractRows($decoded);
        $fieldSummary = $this->summarizeFields($rows);
        $dateFields = array_values(array_filter(
            array_keys($fieldSummary),
            fn (string $key) => $this->looksLikeDateField($key, $fieldSummary[$key]['sample'] ?? null),
        ));

        return $this->json([
            'status' => $status,
            'path' => $normalizedPath,
            'query_used' => $query,
            'row_count_sampled' => count($rows),
            'total_hint' => $decoded['meta']['total'] ?? $decoded['total'] ?? null,
            'date_fields' => $dateFields,
            'fields' => $fieldSummary,
            'sample_row' => $rows[0] ?? null,
            'guidance' => [
                'Use exatamente os nomes em fields/date_fields no TSX — não invente aliases.',
                'Filtros de período: prefira janela relativa (últimos 12 meses via new Date()), nunca ano fixo.',
                'Se row_count_sampled=0 com filtro estreito, amplie from/to ou remova o filtro e re-amostre.',
                'amount/valores monetários podem ser string — some com Number(x ?? 0) ou groupByPeriod/topNWithOthers.',
            ],
        ]);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'method' => $schema->string()->description('Somente GET.')->required(false),
            'path' => $schema->string()->description('Path absoluto /api/v1/...')->required(),
            'query' => $schema->object()->description('Query string opcional (from, to, type, per_page…).'),
        ];
    }

    /**
     * @param  array<string, mixed>  $decoded
     * @return list<array<string, mixed>>
     */
    private function extractRows(array $decoded): array
    {
        $data = $decoded['data'] ?? null;

        if (is_array($data)) {
            if ($data === []) {
                return [];
            }

            if (array_is_list($data)) {
                return array_values(array_filter($data, 'is_array'));
            }

            return [$data];
        }

        if (array_is_list($decoded)) {
            return array_values(array_filter($decoded, 'is_array'));
        }

        return [];
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     * @return array<string, array{type: string, sample: mixed}>
     */
    private function summarizeFields(array $rows): array
    {
        $summary = [];

        foreach (array_slice($rows, 0, 5) as $row) {
            foreach ($row as $key => $value) {
                if (! is_string($key)) {
                    continue;
                }

                if (isset($summary[$key])) {
                    continue;
                }

                $summary[$key] = [
                    'type' => $this->phpType($value),
                    'sample' => $this->truncateSample($value),
                ];
            }
        }

        return $summary;
    }

    private function phpType(mixed $value): string
    {
        return match (true) {
            is_null($value) => 'null',
            is_bool($value) => 'boolean',
            is_int($value) => 'integer',
            is_float($value) => 'number',
            is_string($value) => 'string',
            is_array($value) => array_is_list($value) ? 'array' : 'object',
            default => 'unknown',
        };
    }

    private function truncateSample(mixed $value): mixed
    {
        if (is_string($value)) {
            return mb_strlen($value) > 120 ? mb_substr($value, 0, 117).'...' : $value;
        }

        if (is_array($value)) {
            $encoded = json_encode($value, JSON_UNESCAPED_UNICODE);

            if (is_string($encoded) && mb_strlen($encoded) > 160) {
                return mb_substr($encoded, 0, 157).'...';
            }

            return $value;
        }

        return $value;
    }

    private function looksLikeDateField(string $key, mixed $sample): bool
    {
        if (preg_match('/(_at|_date|date|from|to|period|quando|data)$/i', $key) === 1) {
            return true;
        }

        if (! is_string($sample) || $sample === '') {
            return false;
        }

        return (bool) preg_match('/^\d{4}-\d{2}-\d{2}/', $sample);
    }
}
