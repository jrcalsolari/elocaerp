<?php

use App\Enums\CommercialDocumentType;
use App\Models\CommercialDocument;
use App\Services\Ai\CockpitIndicatorService;
use Database\Seeders\DatabaseSeeder;

require_once __DIR__.'/../../Helpers/TenantHelpers.php';

beforeEach(function () {
    $this->seed(DatabaseSeeder::class);
    actingAsTenantUser();
});

test('agenda de hoje conta ordem de serviço pelo prazo due_at', function () {
    CommercialDocument::query()->create([
        'type' => CommercialDocumentType::ServiceOrder,
        'number' => 'OS-AGENDA-HOJE',
        'status' => 'open',
        'due_at' => now(),
        'subtotal' => 10,
        'total' => 10,
    ]);

    CommercialDocument::query()->create([
        'type' => CommercialDocumentType::ServiceOrder,
        'number' => 'OS-AGENDA-CANCELADA',
        'status' => 'cancelled',
        'due_at' => now(),
        'subtotal' => 10,
        'total' => 10,
    ]);

    CommercialDocument::query()->create([
        'type' => CommercialDocumentType::ServiceOrder,
        'number' => 'OS-AGENDA-AMANHA',
        'status' => 'open',
        'due_at' => now()->addDay(),
        'subtotal' => 10,
        'total' => 10,
    ]);

    $agenda = app(CockpitIndicatorService::class)->todayAgenda();

    expect($agenda)->not->toHaveKey('error')
        ->and($agenda['service_orders_due_today'])->toBe(1);
});
