<?php

namespace App\Jobs;

use App\Services\Fiscal\FiscalCatalogSyncService;
use App\Services\Fiscal\TaxSituationCodeCache;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class RefreshTaxSituationCodeCacheJob implements ShouldQueue
{
    use Queueable;

    public function handle(TaxSituationCodeCache $cache, FiscalCatalogSyncService $catalogs): void
    {
        $catalogs->syncClassTrib();
        $catalogs->syncCstIbsCbs();
        $cache->refresh();
    }
}
