<?php

use App\Models\FinancialTitle;
use App\Models\Partner;
use App\Services\Financial\FinancialTitleSummaryService;
use App\Services\Partner\PartnerInsightService;
use Database\Seeders\DatabaseSeeder;

require_once __DIR__.'/../../Helpers/TenantHelpers.php';

beforeEach(function () {
    $this->seed(DatabaseSeeder::class);
});

test('cartão a vencer soma o saldo do título parcial', function () {
    actingAsTenantUser();

    FinancialTitle::query()->create([
        'type' => 'receivable',
        'status' => 'partial',
        'description' => 'QA saldo parcial',
        'amount' => 25,
        'paid_amount' => 12.50,
        'due_date' => now()->addDays(2)->toDateString(),
        'issue_date' => now()->toDateString(),
    ]);

    $summary = app(FinancialTitleSummaryService::class)->summarize(
        FinancialTitle::query()->where('description', 'QA saldo parcial'),
    );

    expect($summary['upcoming']['count'])->toBe(1)
        ->and($summary['upcoming']['total'])->toBe(12.5)
        ->and($summary['open']['total'])->toBe(12.5);
});

test('insight do parceiro desconta o que já foi pago no vencido', function () {
    actingAsTenantUser();

    $partner = Partner::query()->first();
    expect($partner)->not->toBeNull();

    $service = app(PartnerInsightService::class);
    $before = $service->forPartner($partner)['financial_titles']['receivable']['overdue_total'];

    FinancialTitle::query()->create([
        'type' => 'receivable',
        'status' => 'partial',
        'partner_id' => $partner->id,
        'description' => 'QA insight parcial',
        'amount' => 80,
        'paid_amount' => 30,
        'due_date' => now()->subDay()->toDateString(),
        'issue_date' => now()->subDays(5)->toDateString(),
    ]);

    FinancialTitle::query()->create([
        'type' => 'receivable',
        'status' => 'cancelled',
        'partner_id' => $partner->id,
        'description' => 'QA insight cancelado',
        'amount' => 100,
        'paid_amount' => 0,
        'due_date' => now()->subDay()->toDateString(),
        'issue_date' => now()->subDays(5)->toDateString(),
    ]);

    $after = $service->forPartner($partner)['financial_titles']['receivable']['overdue_total'];

    expect(round($after - $before, 2))->toBe(50.0);
});
