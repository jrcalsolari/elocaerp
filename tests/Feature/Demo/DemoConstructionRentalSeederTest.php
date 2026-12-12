<?php

use App\Enums\CommercialDocumentType;
use App\Models\CommercialDocument;
use App\Models\Partner;
use App\Models\Product;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\DemoConstructionRentalSeeder;

require_once __DIR__.'/../../Helpers/TenantHelpers.php';

beforeEach(function () {
    $this->seed(DatabaseSeeder::class);
});

test('demo construction rental seeder e idempotente ao rodar duas vezes', function () {
    withTenant(fn () => $this->seed(DemoConstructionRentalSeeder::class));

    $countsAfterSecond = withTenant(function () {
        $this->seed(DemoConstructionRentalSeeder::class);

        return snapshotDemoVolumeCounts();
    });

    $countsAfterThird = withTenant(function () {
        $this->seed(DemoConstructionRentalSeeder::class);

        return snapshotDemoVolumeCounts();
    });

    expect($countsAfterThird)->toBe($countsAfterSecond)
        ->and($countsAfterSecond['quotations'])->toBe(25)
        ->and($countsAfterSecond['rentals'])->toBe(25)
        ->and($countsAfterSecond['sales'])->toBe(25)
        ->and($countsAfterSecond['clients'])->toBeGreaterThanOrEqual(40)
        ->and($countsAfterSecond['products'])->toBeGreaterThanOrEqual(40);
});

/**
 * @return array{quotations: int, rentals: int, sales: int, clients: int, products: int}
 */
function snapshotDemoVolumeCounts(): array
{
    return [
        'quotations' => CommercialDocument::query()->where('type', CommercialDocumentType::Quotation)->count(),
        'rentals' => CommercialDocument::query()->where('type', CommercialDocumentType::Rental)->count(),
        'sales' => CommercialDocument::query()->where('type', CommercialDocumentType::Sale)->count(),
        'clients' => Partner::query()->where('is_client', true)->count(),
        'products' => Product::query()->count(),
    ];
}
