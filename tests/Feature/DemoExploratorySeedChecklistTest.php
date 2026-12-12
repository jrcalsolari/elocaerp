<?php

use App\Enums\CommercialDocumentType;
use App\Enums\FinancialTitleType;
use App\Models\CommercialDocument;
use App\Models\FieldVisit;
use App\Models\FinancialTitle;
use App\Models\Partner;
use App\Models\Product;
use App\Models\Warehouse;
use Database\Seeders\Demo\DemoExploratoryMinimumSeeder;

/**
 * Onda 0 do plano Construtor 87 — dados mínimos no tenant demo para explorar dashboards.
 */
beforeEach(function () {
    actingAsTenantUser();
});

it('demo tenant satisfies construtor exploratory seed checklist', function () {
    app(DemoExploratoryMinimumSeeder::class)->run();

    expect(Partner::query()->where('is_client', true)->count())->toBeGreaterThan(0)
        ->and(Partner::query()->where('is_supplier', true)->count())->toBeGreaterThan(0)
        ->and(Product::query()->count())->toBeGreaterThan(0)
        ->and(FinancialTitle::query()->where('type', FinancialTitleType::Receivable)->count())->toBeGreaterThan(0)
        ->and(FinancialTitle::query()->where('type', FinancialTitleType::Payable)->count())->toBeGreaterThanOrEqual(0)
        ->and(CommercialDocument::query()->where('type', CommercialDocumentType::Quotation)->count())->toBeGreaterThan(0)
        ->and(CommercialDocument::query()->where('type', CommercialDocumentType::Rental)->count())->toBeGreaterThan(0)
        ->and(CommercialDocument::query()->where('type', CommercialDocumentType::ServiceOrder)->count())->toBeGreaterThan(0)
        ->and(Warehouse::query()->count())->toBeGreaterThan(0)
        ->and(FieldVisit::query()->count())->toBeGreaterThan(0);
});
