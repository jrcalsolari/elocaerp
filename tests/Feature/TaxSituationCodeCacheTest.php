<?php

use App\Jobs\RefreshTaxSituationCodeCacheJob;
use App\Services\Fiscal\FiscalCatalogSyncService;
use App\Services\Fiscal\TaxSituationCodeCache;
use App\Support\Cache\GlobalCache;
use App\Support\Fiscal\TaxSituationCatalog;

test('cache global aquece a partir do catálogo oficial', function () {
    GlobalCache::repository()->forget(TaxSituationCodeCache::CACHE_KEY);

    $cache = app(TaxSituationCodeCache::class);
    $all = $cache->all();

    expect($all['icms'])->not->toBeEmpty()
        ->and($all['ipi'])->not->toBeEmpty()
        ->and($cache->codesFor('ipi'))->toContain('50')
        ->and($cache->codesFor('icms'))->toContain('00')
        ->and($cache->codesFor('icms'))->toContain('101')
        ->and($cache->codesFor('calculation_type'))->toContain('percentual')
        ->and(GlobalCache::repository()->has(TaxSituationCodeCache::CACHE_KEY))->toBeTrue();
});

test('comando artisan atualiza o cache global de CST', function () {
    GlobalCache::repository()->forget(TaxSituationCodeCache::CACHE_KEY);

    $this->artisan('fiscal:refresh-tax-situation-codes')
        ->expectsOutput('Cache global de CST atualizado.')
        ->assertSuccessful();

    expect(GlobalCache::repository()->get(TaxSituationCodeCache::CACHE_KEY))
        ->toBe(TaxSituationCatalog::forForm());
});

test('job diário atualiza o cache global de CST', function () {
    GlobalCache::repository()->put(TaxSituationCodeCache::CACHE_KEY, ['ipi' => []], now()->addDay());

    (new RefreshTaxSituationCodeCacheJob)->handle(app(TaxSituationCodeCache::class), app(FiscalCatalogSyncService::class));

    $cached = GlobalCache::repository()->get(TaxSituationCodeCache::CACHE_KEY);

    expect($cached)->toBe(TaxSituationCatalog::forForm())
        ->and($cached['pis'])->toHaveCount(count($cached['cofins']));
});
