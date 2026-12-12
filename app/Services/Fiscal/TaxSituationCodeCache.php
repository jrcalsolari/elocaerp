<?php

namespace App\Services\Fiscal;

use App\Support\Cache\GlobalCache;
use App\Support\Fiscal\TaxSituationCatalog;

class TaxSituationCodeCache
{
    public const CACHE_KEY = 'fiscal:tax-situation-codes';

    public const TTL_DAYS = 1;

    /**
     * @return array<string, list<array{code: string, description: string, group?: string}>>
     */
    public function all(): array
    {
        $cached = GlobalCache::repository()->get(self::CACHE_KEY);

        if (is_array($cached) && $cached !== [] && isset($cached['calculation_type'])) {
            return $cached;
        }

        return $this->refresh();
    }

    /**
     * @return list<array{code: string, description: string, group?: string}>
     */
    public function optionsFor(string $type): array
    {
        return $this->all()[$type] ?? [];
    }

    /**
     * @return list<string>
     */
    public function codesFor(string $type): array
    {
        return array_values(array_column($this->optionsFor($type), 'code'));
    }

    /**
     * @return array<string, list<array{code: string, description: string, group?: string}>>
     */
    public function refresh(): array
    {
        $catalog = TaxSituationCatalog::forForm();

        GlobalCache::repository()->put(self::CACHE_KEY, $catalog, now()->addDays(self::TTL_DAYS));

        return $catalog;
    }
}
