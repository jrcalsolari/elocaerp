<?php

use App\Enums\AvailabilityType;
use App\Enums\CommitmentType;
use App\Models\CommercialDocument;
use App\Models\Inspection;
use App\Models\OperationalCommitment;
use App\Models\ReturnEntry;
use App\Models\Shipment;
use App\Support\Automation\AutomationRunSubjectPresenter;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Support\Facades\Route;

require_once __DIR__.'/../../Helpers/TenantHelpers.php';

beforeEach(function () {
    $this->seed(DatabaseSeeder::class);
    actingAsTenantUser();
});

test('automação abre reserva, envio, retorno e vistoria no modal da listagem', function () {
    $links = withTenant(function () {
        $reservation = OperationalCommitment::query()->create([
            'commitment_type' => CommitmentType::Reservation,
            'availability_type' => AvailabilityType::Reserved,
            'start_date' => now()->toDateString(),
            'end_date' => now()->addDay()->toDateString(),
            'status' => 'active',
        ]);

        $shipment = Shipment::query()->create([
            'status' => 'shipped',
            'occurred_at' => now(),
        ]);

        $return = ReturnEntry::query()->create([
            'status' => 'completed',
            'occurred_at' => now(),
        ]);

        $inspection = Inspection::query()->create([
            'status' => 'approved',
            'occurred_at' => now(),
        ]);

        return [
            'reservation' => AutomationRunSubjectPresenter::forRun(CommercialDocument::class, $reservation->id),
            'shipment' => AutomationRunSubjectPresenter::forRun(CommercialDocument::class, $shipment->id),
            'return' => AutomationRunSubjectPresenter::forRun(CommercialDocument::class, $return->id),
            'inspection' => AutomationRunSubjectPresenter::forRun(CommercialDocument::class, $inspection->id),
        ];
    });

    expect($links['reservation']['route_name'])->toBe('operation.commitments.index')
        ->and($links['reservation']['modal_type'])->toBe('show')
        ->and(Route::has($links['reservation']['route_name']))->toBeTrue();

    expect($links['shipment']['route_name'])->toBe('operation.shipments.index')
        ->and($links['shipment']['modal_type'])->toBe('show')
        ->and(Route::has($links['shipment']['route_name']))->toBeTrue();

    expect($links['return']['route_name'])->toBe('operation.rental-returns.index')
        ->and($links['return']['modal_type'])->toBe('show')
        ->and(Route::has($links['return']['route_name']))->toBeTrue();

    expect($links['inspection']['route_name'])->toBe('operation.inspections.index')
        ->and($links['inspection']['modal_type'])->toBe('show')
        ->and(Route::has($links['inspection']['route_name']))->toBeTrue();
});
