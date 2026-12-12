<?php

namespace App\Services\Integrations;

use App\Models\Ncm;
use App\Support\Cache\IntegrationCache;
use Illuminate\Contracts\Cache\Repository;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Throwable;

class BrasilApiNcmService
{
    private const BASE_URL = 'https://brasilapi.com.br/api/ncm/v1';

    /** Cache da listagem completa (sync) e lookup unitário — no máximo 1 consulta/dia à API por chave. */
    private const CACHE_TTL_DAYS = 1;

    /**
     * @return array<string, mixed>|null
     */
    public function lookup(string $code): ?array
    {
        $digits = Ncm::normalizeCode($code);

        if ($digits === null) {
            return null;
        }

        $cache = IntegrationCache::repository();
        $cacheKey = "brasilapi:ncm:v2:{$digits}";

        if ($cache->has($cacheKey)) {
            $cached = $cache->get($cacheKey);

            return is_array($cached) ? $this->scalarRow($cached) : null;
        }

        $response = Http::timeout(10)->get(self::BASE_URL."/{$digits}");

        if ($response->status() === 404) {
            return null;
        }

        if (! $response->successful()) {
            throw new RuntimeException('BrasilAPI indisponível para consulta de NCM.');
        }

        $data = $response->json();

        if (! is_array($data)) {
            return null;
        }

        $result = Ncm::attributesFromApi($data);

        if ($result === []) {
            return null;
        }

        $this->remember($cache, $cacheKey, $result);

        return $result;
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function listAll(): array
    {
        $cache = IntegrationCache::repository();
        $cacheKey = 'brasilapi:ncm:v2:all';

        if ($cache->has($cacheKey)) {
            /** @var list<array<string, mixed>> $cached */
            $cached = $cache->get($cacheKey);

            return array_values(array_map($this->scalarRow(...), $cached));
        }

        $response = Http::timeout(60)->get(self::BASE_URL);

        if (! $response->successful()) {
            throw new RuntimeException('BrasilAPI indisponível para listagem de NCMs.');
        }

        $data = $response->json();

        if (! is_array($data)) {
            throw new RuntimeException('Resposta inválida da BrasilAPI para NCMs.');
        }

        $mapped = [];

        foreach ($data as $item) {
            if (! is_array($item)) {
                continue;
            }

            $attributes = Ncm::attributesFromApi($item);

            if ($attributes !== []) {
                $mapped[] = $attributes;
            }
        }

        $this->remember($cache, $cacheKey, $mapped);

        return $mapped;
    }

    /**
     * A consulta já foi feita. Falha ao gravar o cache não pode desfazer a sincronização.
     *
     * @param  array<string, mixed>|list<array<string, mixed>>  $value
     */
    private function remember(Repository $cache, string $key, array $value): void
    {
        try {
            $cache->put($key, $value, now()->addDays(self::CACHE_TTL_DAYS));
        } catch (Throwable) {
            //
        }
    }

    /**
     * O cache não pode guardar objetos. Carbon serializado volta como classe incompleta
     * e o fill da NCM quebra na segunda leitura.
     *
     * @param  array<string, mixed>  $row
     * @return array<string, mixed>
     */
    private function scalarRow(array $row): array
    {
        foreach ($row as $key => $value) {
            if ($value instanceof \DateTimeInterface) {
                $row[$key] = $value->format('Y-m-d H:i:s');
            } elseif (is_object($value)) {
                $row[$key] = null;
            }
        }

        return $row;
    }
}
