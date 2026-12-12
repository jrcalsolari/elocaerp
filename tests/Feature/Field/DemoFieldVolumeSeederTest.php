<?php

use App\Enums\CommercialDocumentType;
use App\Models\Branch;
use App\Models\CommercialDocument;
use App\Models\FieldActivityType;
use App\Models\FieldTechnician;
use App\Models\FieldVisit;
use App\Models\Partner;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\Demo\DemoConstructionRentalContext;
use Database\Seeders\Demo\DemoFieldVolumeSeeder;

require_once __DIR__.'/../../Helpers/TenantHelpers.php';

beforeEach(function () {
    $this->seed(DatabaseSeeder::class);
});

test('DemoFieldVolumeSeeder popula cadastros e visitas de forma idempotente', function () {
    withTenant(function () {
        $freeOrders = CommercialDocument::query()
            ->where('type', CommercialDocumentType::ServiceOrder)
            ->whereDoesntHave('fieldVisits')
            ->count();

        if ($freeOrders < 8) {
            $branch = Branch::query()->where('active', true)->first();
            $partner = Partner::query()->where('is_client', true)->first();

            for ($i = 0; $i < 8 - $freeOrders; $i++) {
                $document = CommercialDocument::query()->create([
                    'type' => CommercialDocumentType::ServiceOrder,
                    'status' => 'open',
                    'number' => 'OS-DEMO-FIELD-'.($i + 1),
                    'branch_id' => $branch->id,
                    'issue_date' => now()->toDateString(),
                ]);

                if ($partner) {
                    $document->attachParty($partner->id, 'customer');
                }
            }
        }

        $context = new DemoConstructionRentalContext;
        $context->adminUser = User::query()->where('email', 'admin@gestaohub.test')->first();

        (new DemoFieldVolumeSeeder)->run($context);
        $typesAfterFirst = FieldActivityType::query()->count();
        $techsAfterFirst = FieldTechnician::query()->count();
        $visitsAfterFirst = FieldVisit::query()->count();

        expect($typesAfterFirst)->toBeGreaterThanOrEqual(3)
            ->and($visitsAfterFirst)->toBeGreaterThanOrEqual(8);

        if (Partner::query()->where('is_employee', true)->exists()) {
            expect($techsAfterFirst)->toBeGreaterThanOrEqual(1);
        }

        (new DemoFieldVolumeSeeder)->run($context);

        expect(FieldActivityType::query()->count())->toBe($typesAfterFirst)
            ->and(FieldVisit::query()->count())->toBe($visitsAfterFirst);

        if ($techsAfterFirst > 0) {
            expect(FieldTechnician::query()->count())->toBe($techsAfterFirst);
        }
    });
});
