<?php

use App\Enums\CommercialDocumentType;
use App\Enums\FieldVisitStatus;
use App\Models\Branch;
use App\Models\CommercialDocument;
use App\Services\Field\FieldVisitService;
use Database\Seeders\DatabaseSeeder;

require_once __DIR__.'/../../Helpers/TenantHelpers.php';

beforeEach(function () {
    $this->seed(DatabaseSeeder::class);
});

test('painel de controle separa impedidas do total em aberto', function () {
    actingAsTenantUser();

    $date = '2027-03-15';
    $branch = Branch::query()->where('active', true)->first();
    $document = CommercialDocument::query()->create([
        'type' => CommercialDocumentType::ServiceOrder,
        'status' => 'open',
        'number' => 'OS-PANEL-METRICS',
        'branch_id' => $branch->id,
        'issue_date' => $date,
    ]);

    $service = app(FieldVisitService::class);

    foreach ([FieldVisitStatus::Scheduled, FieldVisitStatus::Completed, FieldVisitStatus::Impeded] as $status) {
        $service->create($document, [
            'scheduled_at' => $date.' 10:00:00',
            'status' => $status->value,
        ]);
    }

    $this->get(route('field.control-panel.index', ['date' => $date]))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('metrics.scheduled', 1)
            ->where('metrics.completed', 1)
            ->where('metrics.impeded', 1));
});
