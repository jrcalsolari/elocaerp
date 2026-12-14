<?php

use App\Services\Fiscal\TaxSituationCodeCache;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Artisan::command('fiscal:refresh-tax-situation-codes', function (TaxSituationCodeCache $cache) {
    $cache->refresh();
    $this->info('Cache global de CST atualizado.');
})->purpose('Atualiza o cache global de códigos CST/CSOSN');

Schedule::command('fiscal:refresh-tax-situation-codes')
    ->daily()
    ->name('fiscal-refresh-tax-situation-codes')
    ->withoutOverlapping(10);

Schedule::command('billing:process-recurring')
    ->dailyAt('06:00')
    ->name('billing-process-recurring')
    ->withoutOverlapping(10);

Schedule::command('notifications:overdue-titles')
    ->dailyAt('07:00')
    ->name('notifications-overdue-titles')
    ->withoutOverlapping(10);

Schedule::command('field:process-recurrences')
    ->dailyAt('05:30')
    ->name('field-process-recurrences')
    ->withoutOverlapping(10);

Schedule::command('field:sync-license-snapshots')
    ->dailyAt('04:00')
    ->name('field-sync-license-snapshots')
    ->withoutOverlapping(10);

Schedule::command('field:issue-license-billing --skip-snapshot')
    ->monthlyOn(1, '05:15')
    ->name('field-issue-license-billing')
    ->withoutOverlapping(10);

Schedule::command('agents:tick')
    ->everyMinute()
    ->name('agents-tick')
    ->withoutOverlapping(10);

Schedule::command('imports:prune')
    ->hourly()
    ->name('imports-prune')
    ->withoutOverlapping(10);

Schedule::command('exchange-rates:sync')
    ->weekdays()
    ->hourlyAt(15)
    ->between('13:00', '20:00')
    ->name('exchange-rates-sync')
    ->withoutOverlapping(10);

Schedule::command('ai-usage:purge-payloads')
    ->dailyAt('03:30')
    ->name('ai-usage-purge-payloads')
    ->withoutOverlapping(30);
