<?php

use App\Models\BillingCycle;
use App\Services\Fiscal\BillingReversalService;
use App\Services\Fiscal\BillingService;
use Database\Seeders\DatabaseSeeder;

require_once __DIR__.'/../Helpers/TenantHelpers.php';

beforeEach(function () {
    $this->seed(DatabaseSeeder::class);
});

test('RN-FAT-28 ciclo gera fatura com snapshot e título líquido', function () {
    $payload = withTenant(function () {
        $cycle = BillingCycle::query()->firstOrFail();
        $cycle->update(['status' => 'pending']);

        $title = app(BillingService::class)->generateFromCycle($cycle);
        $title->load('fiscalDocument');

        return [
            'amount' => (float) $title->amount,
            'gross_amount' => (float) $title->gross_amount,
            'withholding_amount' => (float) $title->withholding_amount,
            'fiscal_document_id' => $title->fiscal_document_id,
            'c_trib_nac' => $title->fiscalDocument?->tax_snapshot['c_trib_nac'] ?? null,
            'document_type' => $title->fiscalDocument?->type?->value,
        ];
    });

    expect($payload['amount'])->toBe($payload['gross_amount'] - $payload['withholding_amount']);
    expect($payload['fiscal_document_id'])->not->toBeNull();
    expect($payload['document_type'])->toBe('rental_invoice');
});

test('RN-FAT-46 estorno devolve ciclo a pending e permite faturar novamente', function () {
    $payload = withTenant(function () {
        $cycle = BillingCycle::query()->firstOrFail();
        $cycle->update(['status' => 'pending']);

        $firstTitle = app(BillingService::class)->generateFromCycle($cycle);
        $cycle->update(['status' => 'invoiced']);

        app(BillingReversalService::class)->reverse($cycle->fresh());
        $statusAfterReverse = $cycle->fresh()->status;

        $secondTitle = app(BillingService::class)->generateFromCycle($cycle->fresh());
        $cycle->fresh()->update(['status' => 'invoiced']);

        return [
            'status_after_reverse' => $statusAfterReverse,
            'first_cancelled' => $firstTitle->fresh()->status,
            'second_open' => $secondTitle->fresh()->status,
            'active_title_id' => $cycle->fresh()->financialTitle?->id,
            'second_title_id' => $secondTitle->id,
            'titles_count' => $cycle->fresh()->financialTitles()->count(),
        ];
    });

    expect($payload['status_after_reverse'])->toBe('pending');
    expect($payload['first_cancelled'])->toBe('cancelled');
    expect($payload['second_open'])->toBe('open');
    expect($payload['active_title_id'])->toBe($payload['second_title_id']);
    expect($payload['titles_count'])->toBe(2);
});
