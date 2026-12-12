<?php

use App\Enums\CommercialDocumentType;
use App\Enums\EntityType;
use App\Enums\FieldVisitStatus;
use App\Models\Branch;
use App\Models\CommercialDocument;
use App\Models\FieldVisit;
use App\Models\Partner;
use App\Services\Field\FieldVisitService;
use App\Services\Status\StatusService;
use Database\Seeders\DatabaseSeeder;

require_once __DIR__.'/../../Helpers/TenantHelpers.php';

beforeEach(function () {
    $this->seed(DatabaseSeeder::class);
});

test('situações de visita existem em status_definitions', function () {
    withTenant(function () {
        $service = app(StatusService::class);
        expect($service->isValid(EntityType::FieldVisit, FieldVisitStatus::Pending->value))->toBeTrue();
        expect($service->isValid(EntityType::FieldVisit, FieldVisitStatus::Completed->value))->toBeTrue();
    });
});

test('usuário autenticado acessa listagem de visitas', function () {
    actingAsTenantUser();

    $this->get(route('field.visits.index'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->has('summary.today')
            ->has('summary.trends')
            ->has('charts.daily'));
});

test('listagem de visitas filtra por summary_card atrasadas', function () {
    actingAsTenantUser();

    withTenant(function () {
        $branch = Branch::query()->where('active', true)->first();
        $document = CommercialDocument::query()->create([
            'type' => CommercialDocumentType::ServiceOrder,
            'status' => 'open',
            'number' => 'OS-SUMMARY-OVERDUE',
            'branch_id' => $branch->id,
            'issue_date' => now()->toDateString(),
        ]);

        $visit = app(FieldVisitService::class)->create($document, [
            'scheduled_at' => now()->subDays(2)->toDateTimeString(),
        ]);
        $visit->update(['status' => FieldVisitStatus::Scheduled->value]);
    });

    $this->get(route('field.visits.index', ['summary_card' => 'overdue']))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('filters.summary_card', 'overdue')
            ->has('items.data', 1));
});

test('cria visita vinculada a ordem de serviço unificada', function () {
    actingAsTenantUser();

    [$serviceOrder] = withTenant(function () {
        $branch = Branch::query()->where('active', true)->first();
        $partner = Partner::query()->where('is_client', true)->first();

        $document = CommercialDocument::query()->create([
            'type' => CommercialDocumentType::ServiceOrder,
            'status' => 'open',
            'number' => 'OS-TEST-001',
            'branch_id' => $branch->id,
            'issue_date' => now()->toDateString(),
        ]);
        $document->attachParty($partner->id, 'customer');

        return [$document];
    });

    $response = $this->post(route('field.visits.store'), [
        'commercial_document_id' => $serviceOrder->id,
    ]);

    $response->assertRedirect();

    withTenant(function () use ($serviceOrder) {
        expect(FieldVisit::query()->where('commercial_document_id', $serviceOrder->id)->count())->toBe(1);
    });
});

test('modal show da visita retorna modalProps com registro', function () {
    actingAsTenantUser();

    $visitId = withTenant(function () {
        $branch = Branch::query()->where('active', true)->first();
        $document = CommercialDocument::query()->create([
            'type' => CommercialDocumentType::ServiceOrder,
            'status' => 'open',
            'number' => 'OS-TEST-MODAL',
            'branch_id' => $branch->id,
            'issue_date' => now()->toDateString(),
        ]);

        return app(FieldVisitService::class)->create($document, [])->id;
    });

    $this->get(route('field.visits.index', [
        '_modal' => 'show',
        '_record' => $visitId,
    ]))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->has('modalProps.record')
            ->where('modalProps.record.id', $visitId)
            ->has('modalProps.transitionStatuses'));
});

test('transiciona visita via rota HTTP', function () {
    actingAsTenantUser();

    [$visitId] = withTenant(function () {
        $branch = Branch::query()->where('active', true)->first();
        $document = CommercialDocument::query()->create([
            'type' => CommercialDocumentType::ServiceOrder,
            'status' => 'open',
            'number' => 'OS-TEST-TRANS',
            'branch_id' => $branch->id,
            'issue_date' => now()->toDateString(),
        ]);
        $visit = app(FieldVisitService::class)->create($document, []);

        return [$visit->id];
    });

    $this->post(route('field.visits.transition', $visitId), [
        'status' => FieldVisitStatus::Scheduled->value,
    ])->assertRedirect();

    withTenant(function () use ($visitId) {
        expect(FieldVisit::query()->find($visitId)?->status)->toBe(FieldVisitStatus::Scheduled->value);
    });
});

test('FieldVisitService transiciona situação com catálogo', function () {
    withTenant(function () {
        $branch = Branch::query()->where('active', true)->first();
        $document = CommercialDocument::query()->create([
            'type' => CommercialDocumentType::ServiceOrder,
            'status' => 'open',
            'number' => 'OS-TEST-002',
            'branch_id' => $branch->id,
            'issue_date' => now()->toDateString(),
        ]);

        $visit = app(FieldVisitService::class)->create($document, []);
        expect($visit->status)->toBe(FieldVisitStatus::Pending->value);

        app(FieldVisitService::class)->transition($visit, FieldVisitStatus::Scheduled, null, false, []);
        expect($visit->fresh()->status)->toBe(FieldVisitStatus::Scheduled->value);
    });
});
