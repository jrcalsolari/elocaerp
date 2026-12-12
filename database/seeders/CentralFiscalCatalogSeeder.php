<?php

namespace Database\Seeders;

use App\Services\Fiscal\FiscalCatalogSyncService;
use Illuminate\Database\Seeder;

class CentralFiscalCatalogSeeder extends Seeder
{
    public function run(): void
    {
        app(FiscalCatalogSyncService::class)->syncClassTrib();
        app(FiscalCatalogSyncService::class)->syncCstIbsCbs();
        app(FiscalCatalogSyncService::class)->syncCredPres();
        app(FiscalCatalogSyncService::class)->syncRateCalendar();
        app(FiscalCatalogSyncService::class)->syncNbs();
        app(FiscalCatalogSyncService::class)->syncInterstateRates();
        app(FiscalCatalogSyncService::class)->syncIndOp();
    }
}
