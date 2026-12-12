<?php

use App\Enums\CommercialDocumentType;
use App\Enums\ControlMode;
use App\Enums\FieldVisitStatus;
use App\Enums\PartnerType;
use App\Mail\FieldVisitEnRouteMail;
use App\Models\Branch;
use App\Models\CommercialDocument;
use App\Models\FieldExpense;
use App\Models\FieldFormTemplate;
use App\Models\FieldGpsPoint;
use App\Models\FieldPending;
use App\Models\FieldPublicLink;
use App\Models\FieldTechnician;
use App\Models\FieldVisit;
use App\Models\FieldVisitAttachment;
use App\Models\FieldVisitStatusEvent;
use App\Models\Partner;
use App\Models\PartnerAddress;
use App\Models\Product;
use App\Models\StockBalance;
use App\Models\TicketDetail;
use App\Models\User;
use App\Models\UserNotification;
use App\Models\Warehouse;
use App\Services\Field\FieldModuleRegistry;
use App\Services\Field\FieldTechnicianResolver;
use App\Services\Organization\TenantSettingService;
use App\Support\Cache\IntegrationCache;
use App\Support\Field\FieldMobilePolicy;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;

require_once __DIR__.'/../../Helpers/TenantHelpers.php';

beforeEach(function () {
    $this->seed(DatabaseSeeder::class);
});

test('API mobile bootstrap retorna marca do tenant', function () {
    actingAsTenantUser();

    $this->getJson(route('api.field.mobile.bootstrap'))
        ->assertOk()
        ->assertJsonStructure([
            'company_name',
            'logo_url',
            'theme' => ['primary', 'header', 'manager_header'],
            'modules',
            'mobile_settings' => [
                'check_in_radius_meters',
                'enforce_completion_checklist',
                'allow_reorder_agenda',
                'allow_out_of_order_start',
                'allow_photo_gallery',
            ],
            'status_catalogs' => [
                'field_visit',
                'field_pending',
                'field_expense',
            ],
        ]);
});

test('bootstrap mobile_settings reflete tenant settings', function () {
    actingAsTenantUser();

    withTenant(function () {
        app(TenantSettingService::class)->set('field.mobile.check_in_radius_m', 450);
        app(TenantSettingService::class)->set('field.mobile.allow_reorder_agenda', true);
    });

    $this->getJson(route('api.field.mobile.bootstrap'))
        ->assertOk()
        ->assertJsonPath('mobile_settings.check_in_radius_meters', 450)
        ->assertJsonPath('mobile_settings.allow_reorder_agenda', true);
});

test('API show visita agendada lista transições mobile válidas', function () {
    $user = actingAsTenantUser();

    $visitId = withTenant(function () use ($user) {
        $branch = Branch::query()->where('active', true)->first();
        $document = CommercialDocument::query()->create([
            'type' => CommercialDocumentType::ServiceOrder,
            'status' => 'open',
            'number' => 'OS-TRANS-MOB',
            'branch_id' => $branch->id,
            'issue_date' => now()->toDateString(),
        ]);

        return FieldVisit::query()->create([
            'responsible_technician_id' => mobileTechnicianFor($user)->id,
            'commercial_document_id' => $document->id,
            'sequence' => 1,
            'status' => FieldVisitStatus::Scheduled->value,
            'scheduled_at' => now(),
        ])->id;
    });

    $this->getJson(route('api.field.visits.show', $visitId))
        ->assertOk()
        ->assertJsonPath('transition_statuses', ['en_route', 'impeded', 'cancelled'])
        ->assertJsonPath('data.sequence', 1)
        ->assertJsonStructure(['data' => ['status_events', 'service_order', 'technician_name']]);
});

test('API field me retorna colaborador vinculado ao usuário', function () {
    $user = actingAsTenantUser();

    withTenant(function () use ($user) {
        $partner = Partner::query()->create([
            'legal_name' => 'Mobile Tech',
            'name' => 'Mobile Tech',
            'type' => 'pf',
            'is_employee' => true,
            'status' => 'active',
        ]);

        FieldTechnician::query()->create([
            'partner_id' => $partner->id,
            'tenant_member_id' => $user->id,
            'license_active' => true,
        ]);
    });

    $this->getJson(route('api.field.me'))
        ->assertOk()
        ->assertJsonPath('technician.name', 'Mobile Tech');
});

test('API field me expõe backpack_warehouse_id quando há mochila', function () {
    $user = actingAsTenantUser();

    $warehouseId = withTenant(function () use ($user) {
        app(TenantSettingService::class)->set(FieldModuleRegistry::SETTING_PREFIX.'stock', true);

        $branch = Branch::query()->where('active', true)->first();
        $partner = Partner::query()->create([
            'legal_name' => 'Tech Mochila',
            'name' => 'Tech Mochila',
            'type' => 'pf',
            'is_employee' => true,
            'status' => 'active',
        ]);

        $technician = FieldTechnician::query()->create([
            'partner_id' => $partner->id,
            'tenant_member_id' => $user->id,
            'license_active' => true,
        ]);

        return Warehouse::query()->create([
            'branch_id' => $branch->id,
            'code' => 'MOCHILA-API',
            'name' => 'Mochila API',
            'active' => true,
            'is_field_backpack' => true,
            'field_technician_id' => $technician->id,
        ])->id;
    });

    $this->getJson(route('api.field.me'))
        ->assertOk()
        ->assertJsonPath('technician.backpack_warehouse_id', $warehouseId);
});

test('API visitas mine sem colaborador vinculado retorna vazio', function () {
    actingAsTenantUser();

    withTenant(function () {
        FieldVisit::query()->create([
            'commercial_document_id' => CommercialDocument::query()->create([
                'type' => CommercialDocumentType::ServiceOrder,
                'status' => 'open',
                'number' => 'OS-NO-TECH',
                'branch_id' => Branch::query()->where('active', true)->value('id'),
                'issue_date' => now()->toDateString(),
            ])->id,
            'sequence' => 1,
            'status' => FieldVisitStatus::Scheduled->value,
            'scheduled_at' => now(),
        ]);
    });

    $this->getJson(route('api.field.visits.index', ['mine' => 1]))
        ->assertOk()
        ->assertJsonPath('data', []);
});

test('API visitas index filtra por data aba e busca de O.S.', function () {
    $user = actingAsTenantUser();

    withTenant(function () use ($user) {
        $branch = Branch::query()->where('active', true)->first();
        $partner = Partner::query()->create([
            'legal_name' => 'Agenda Cliente',
            'name' => 'Agenda Cliente',
            'type' => 'pf',
            'is_employee' => true,
            'status' => 'active',
        ]);
        $technician = FieldTechnician::query()->create([
            'partner_id' => $partner->id,
            'tenant_member_id' => $user->id,
            'license_active' => true,
        ]);

        $document = CommercialDocument::query()->create([
            'type' => CommercialDocumentType::ServiceOrder,
            'status' => 'open',
            'number' => 'OS-AGENDA-99',
            'branch_id' => $branch->id,
            'issue_date' => now()->toDateString(),
        ]);

        FieldVisit::query()->create([
            'commercial_document_id' => $document->id,
            'sequence' => 1,
            'status' => FieldVisitStatus::Scheduled->value,
            'responsible_technician_id' => $technician->id,
            'scheduled_at' => now(),
        ]);

        FieldVisit::query()->create([
            'commercial_document_id' => $document->id,
            'sequence' => 2,
            'status' => FieldVisitStatus::Completed->value,
            'responsible_technician_id' => $technician->id,
            'scheduled_at' => now(),
        ]);
    });

    $today = now()->toDateString();

    $this->getJson(route('api.field.visits.index', [
        'mine' => 1,
        'date' => $today,
        'tab' => 'scheduled',
    ]))
        ->assertOk()
        ->assertJsonPath('meta.date', $today)
        ->assertJsonPath('meta.tab', 'scheduled')
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.service_order.number', 'OS-AGENDA-99');

    $this->getJson(route('api.field.visits.index', [
        'mine' => 1,
        'date' => $today,
        'tab' => 'completed',
    ]))
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.status', FieldVisitStatus::Completed->value);

    $this->getJson(route('api.field.visits.index', [
        'mine' => 1,
        'date' => $today,
        'tab' => 'scheduled',
        'q' => 'INEXISTENTE',
    ]))
        ->assertOk()
        ->assertJsonCount(0, 'data');
});

test('API visitas mine filtra pelo responsável', function () {
    $user = actingAsTenantUser();

    [$technicianId, $otherVisitId] = withTenant(function () use ($user) {
        $branch = Branch::query()->where('active', true)->first();
        $partner = Partner::query()->create([
            'legal_name' => 'Mine Tech',
            'name' => 'Mine Tech',
            'type' => 'pf',
            'is_employee' => true,
            'status' => 'active',
        ]);

        $technician = FieldTechnician::query()->create([
            'partner_id' => $partner->id,
            'tenant_member_id' => $user->id,
            'license_active' => true,
        ]);

        $otherTech = FieldTechnician::query()->create([
            'partner_id' => Partner::query()->create([
                'legal_name' => 'Outro Tech',
                'name' => 'Outro Tech',
                'type' => 'pf',
                'is_employee' => true,
                'status' => 'active',
            ])->id,
            'license_active' => true,
        ]);

        $document = CommercialDocument::query()->create([
            'type' => CommercialDocumentType::ServiceOrder,
            'status' => 'open',
            'number' => 'OS-MOB-1',
            'branch_id' => $branch->id,
            'issue_date' => now()->toDateString(),
        ]);

        $mine = FieldVisit::query()->create([
            'commercial_document_id' => $document->id,
            'sequence' => 1,
            'status' => FieldVisitStatus::Scheduled->value,
            'responsible_technician_id' => $technician->id,
            'scheduled_at' => now(),
        ]);

        $other = FieldVisit::query()->create([
            'commercial_document_id' => $document->id,
            'sequence' => 2,
            'status' => FieldVisitStatus::Scheduled->value,
            'responsible_technician_id' => $otherTech->id,
            'scheduled_at' => now(),
        ]);

        return [$technician->id, $other->id];
    });

    $response = $this->getJson(route('api.field.visits.index', ['mine' => 1]));
    $response->assertOk();

    $mineVisitId = withTenant(fn () => FieldVisit::query()->where('responsible_technician_id', $technicianId)->value('id'));
    $ids = collect($response->json('data'))->pluck('id');
    expect($ids)->toContain($mineVisitId);
    expect($ids)->not->toContain($otherVisitId);
});

test('transição mobile bloqueia colaborador que não é responsável', function () {
    $user = actingAsTenantUser();

    $visitId = withTenant(function () use ($user) {
        $branch = Branch::query()->where('active', true)->first();
        $partner = Partner::query()->create([
            'legal_name' => 'Block Tech',
            'name' => 'Block Tech',
            'type' => 'pf',
            'is_employee' => true,
            'status' => 'active',
        ]);

        FieldTechnician::query()->create([
            'partner_id' => $partner->id,
            'tenant_member_id' => $user->id,
            'license_active' => true,
        ]);

        $otherTech = FieldTechnician::query()->create([
            'partner_id' => Partner::query()->create([
                'legal_name' => 'Resp Tech',
                'name' => 'Resp Tech',
                'type' => 'pf',
                'is_employee' => true,
                'status' => 'active',
            ])->id,
            'license_active' => true,
        ]);

        $document = CommercialDocument::query()->create([
            'type' => CommercialDocumentType::ServiceOrder,
            'status' => 'open',
            'number' => 'OS-MOB-2',
            'branch_id' => $branch->id,
            'issue_date' => now()->toDateString(),
        ]);

        $visit = FieldVisit::query()->create([
            'commercial_document_id' => $document->id,
            'sequence' => 1,
            'status' => FieldVisitStatus::Scheduled->value,
            'responsible_technician_id' => $otherTech->id,
            'scheduled_at' => now(),
        ]);

        return $visit->id;
    });

    $this->postJson(route('api.field.visits.transition', $visitId), [
        'status' => FieldVisitStatus::EnRoute->value,
    ])->assertStatus(422);

    $this->postJson(route('api.field.visits.transition', $visitId), [
        'status' => FieldVisitStatus::EnRoute->value,
    ], ['X-LocERP-Field-App' => 'manager'])
        ->assertOk();
});

test('API index visita expõe coordenadas do endereço para mapa', function () {
    $user = actingAsTenantUser();

    withTenant(function () use ($user) {
        $branch = Branch::query()->where('active', true)->first();
        $partner = Partner::query()->create([
            'legal_name' => 'Cliente Mapa',
            'name' => 'Cliente Mapa',
            'type' => 'pf',
            'is_customer' => true,
            'status' => 'active',
        ]);
        $technician = FieldTechnician::query()->create([
            'partner_id' => Partner::query()->create([
                'legal_name' => 'Tech Mapa',
                'name' => 'Tech Mapa',
                'type' => 'pf',
                'is_employee' => true,
                'status' => 'active',
            ])->id,
            'tenant_member_id' => $user->id,
            'license_active' => true,
        ]);
        $address = PartnerAddress::query()->create([
            'partner_id' => $partner->id,
            'street' => 'Av. Paulista',
            'city' => 'São Paulo',
            'latitude' => -23.561414,
            'longitude' => -46.655881,
        ]);
        $document = CommercialDocument::query()->create([
            'type' => CommercialDocumentType::ServiceOrder,
            'status' => 'open',
            'number' => 'OS-MAP-1',
            'branch_id' => $branch->id,
            'issue_date' => now()->toDateString(),
        ]);

        FieldVisit::query()->create([
            'commercial_document_id' => $document->id,
            'partner_address_id' => $address->id,
            'sequence' => 1,
            'status' => FieldVisitStatus::Scheduled->value,
            'responsible_technician_id' => $technician->id,
            'scheduled_at' => now(),
        ]);
    });

    $this->getJson(route('api.field.visits.index', [
        'mine' => 1,
        'date' => now()->toDateString(),
        'tab' => 'scheduled',
    ]))
        ->assertOk()
        ->assertJsonPath('data.0.latitude', -23.561414)
        ->assertJsonPath('data.0.longitude', -46.655881);
});

test('API visitas index inclui resumo do dia em meta', function () {
    actingAsTenantUser();

    withTenant(function () {
        $branch = Branch::query()->where('active', true)->first();
        $document = CommercialDocument::query()->create([
            'type' => CommercialDocumentType::ServiceOrder,
            'status' => 'open',
            'number' => 'OS-SUMMARY',
            'branch_id' => $branch->id,
            'issue_date' => now()->toDateString(),
        ]);
        FieldVisit::query()->create([
            'commercial_document_id' => $document->id,
            'sequence' => 1,
            'status' => FieldVisitStatus::Scheduled->value,
            'scheduled_at' => now(),
        ]);
        FieldVisit::query()->create([
            'commercial_document_id' => $document->id,
            'sequence' => 2,
            'status' => FieldVisitStatus::Completed->value,
            'scheduled_at' => now(),
        ]);
    });

    $this->getJson(route('api.field.visits.index', [
        'date' => now()->toDateString(),
        'tab' => 'scheduled',
    ]))
        ->assertOk()
        ->assertJsonPath('meta.summary.scheduled', 1)
        ->assertJsonPath('meta.summary.completed', 1)
        ->assertJsonPath('meta.summary.total', 2);
});

test('API patch dispatch reassigna colaborador e notifica in-app', function () {
    $user = actingAsTenantUser();

    $visitId = null;
    $techB = null;

    withTenant(function () use (&$visitId, &$techB, $user) {
        $branch = Branch::query()->where('active', true)->first();
        $techA = FieldTechnician::query()->create([
            'partner_id' => Partner::query()->create([
                'legal_name' => 'Dispatch A',
                'name' => 'Dispatch A',
                'type' => 'pf',
                'is_employee' => true,
                'status' => 'active',
            ])->id,
            'license_active' => true,
        ]);
        $techB = FieldTechnician::query()->create([
            'partner_id' => Partner::query()->create([
                'legal_name' => 'Dispatch B',
                'name' => 'Dispatch B',
                'type' => 'pf',
                'is_employee' => true,
                'status' => 'active',
            ])->id,
            'tenant_member_id' => $user->id,
            'license_active' => true,
        ]);
        $document = CommercialDocument::query()->create([
            'type' => CommercialDocumentType::ServiceOrder,
            'status' => 'open',
            'number' => 'OS-DISPATCH-PATCH',
            'branch_id' => $branch->id,
            'issue_date' => now()->toDateString(),
        ]);
        $visitId = FieldVisit::query()->create([
            'commercial_document_id' => $document->id,
            'sequence' => 1,
            'status' => FieldVisitStatus::Scheduled->value,
            'responsible_technician_id' => $techA->id,
            'scheduled_at' => now(),
        ])->id;
    });

    $this->patchJson(route('api.field.visits.dispatch.update', $visitId), [
        'responsible_technician_id' => $techB->id,
    ])->assertOk();

    withTenant(function () use ($visitId, $techB, $user) {
        expect(FieldVisit::query()->findOrFail($visitId)->responsible_technician_id)->toBe($techB->id);
        expect(UserNotification::query()->where('tenant_member_id', $user->id)->where('event_key', 'field.visit.assigned')->count())->toBe(1);
    });
});

test('API mobile pendências e despesas do colaborador', function () {
    $user = actingAsTenantUser();

    [$visitId, $technicianId] = withTenant(function () use ($user) {
        $branch = Branch::query()->where('active', true)->first();
        $technician = FieldTechnician::query()->create([
            'partner_id' => Partner::query()->create([
                'legal_name' => 'Exec Tech',
                'name' => 'Exec Tech',
                'type' => 'pf',
                'is_employee' => true,
                'status' => 'active',
            ])->id,
            'tenant_member_id' => $user->id,
            'license_active' => true,
        ]);
        $document = CommercialDocument::query()->create([
            'type' => CommercialDocumentType::ServiceOrder,
            'status' => 'open',
            'number' => 'OS-EXEC',
            'branch_id' => $branch->id,
            'issue_date' => now()->toDateString(),
        ]);
        $visitId = FieldVisit::query()->create([
            'commercial_document_id' => $document->id,
            'sequence' => 1,
            'status' => FieldVisitStatus::Scheduled->value,
            'responsible_technician_id' => $technician->id,
            'scheduled_at' => now(),
        ])->id;

        return [$visitId, $technician->id];
    });

    $this->postJson(route('api.field.mobile.pendings.store'), [
        'field_visit_id' => $visitId,
        'title' => 'Peça faltando',
    ])->assertCreated();

    $this->postJson(route('api.field.mobile.expenses.store'), [
        'field_visit_id' => $visitId,
        'amount' => 22.5,
        'description' => 'Estacionamento',
    ])->assertCreated();

    $this->getJson(route('api.field.mobile.pendings.index'))
        ->assertOk()
        ->assertJsonPath('data.0.title', 'Peça faltando');

    $this->getJson(route('api.field.mobile.expenses.index'))
        ->assertOk()
        ->assertJsonPath('data.0.amount', 22.5);

    $this->getJson(route('api.field.mobile.productivity'))
        ->assertOk()
        ->assertJsonStructure(['completed_30d', 'scheduled_open']);
});

test('API show gestor inclui execution com formulários e pendências', function () {
    actingAsTenantUser();

    $visitId = withTenant(function () {
        $branch = Branch::query()->where('active', true)->first();
        $document = CommercialDocument::query()->create([
            'type' => CommercialDocumentType::ServiceOrder,
            'status' => 'open',
            'number' => 'OS-EXEC2',
            'branch_id' => $branch->id,
            'issue_date' => now()->toDateString(),
        ]);
        $visitId = FieldVisit::query()->create([
            'commercial_document_id' => $document->id,
            'sequence' => 1,
            'status' => FieldVisitStatus::Scheduled->value,
            'scheduled_at' => now(),
        ])->id;
        FieldPending::query()->create([
            'commercial_document_id' => $document->id,
            'field_visit_id' => $visitId,
            'title' => 'Pendência gestor',
            'status' => 'open',
        ]);
        $technician = FieldTechnician::query()->create([
            'partner_id' => Partner::query()->create([
                'legal_name' => 'Tech Despesa',
                'name' => 'Tech Despesa',
                'type' => 'pf',
                'status' => 'active',
            ])->id,
            'license_active' => true,
        ]);
        FieldExpense::query()->create([
            'field_visit_id' => $visitId,
            'field_technician_id' => $technician->id,
            'amount' => 88.9,
            'description' => 'Estacionamento',
            'status' => 'submitted',
            'receipt_image' => 'data:image/jpeg;base64,/9j/receipt',
        ]);

        return $visitId;
    });

    $this->getJson(route('api.field.visits.show', $visitId), [
        'X-LocERP-Field-App' => 'manager',
    ])
        ->assertOk()
        ->assertJsonPath('execution.pendings.0.title', 'Pendência gestor')
        ->assertJsonPath('execution.expenses.0.description', 'Estacionamento')
        ->assertJsonPath('execution.expenses.0.amount', 88.9);

    $this->getJson(route('api.field.visits.expenses.index', $visitId), [
        'X-LocERP-Field-App' => 'manager',
    ])
        ->assertOk()
        ->assertJsonPath('data.0.description', 'Estacionamento')
        ->assertJsonPath('data.0.has_receipt', true)
        ->assertJsonPath('data.0.receipt_image', 'data:image/jpeg;base64,/9j/receipt');
});

test('API sync push processa pendência e despesa enfileiradas', function () {
    $user = actingAsTenantUser();

    $visitId = withTenant(function () use ($user) {
        $branch = Branch::query()->where('active', true)->first();
        $technician = FieldTechnician::query()->create([
            'partner_id' => Partner::query()->create([
                'legal_name' => 'Sync Tech',
                'name' => 'Sync Tech',
                'type' => 'pf',
                'is_employee' => true,
                'status' => 'active',
            ])->id,
            'tenant_member_id' => $user->id,
            'license_active' => true,
        ]);
        $document = CommercialDocument::query()->create([
            'type' => CommercialDocumentType::ServiceOrder,
            'status' => 'open',
            'number' => 'OS-SYNC',
            'branch_id' => $branch->id,
            'issue_date' => now()->toDateString(),
        ]);

        return FieldVisit::query()->create([
            'commercial_document_id' => $document->id,
            'sequence' => 1,
            'status' => FieldVisitStatus::Scheduled->value,
            'responsible_technician_id' => $technician->id,
            'scheduled_at' => now(),
        ])->id;
    });

    $this->postJson(route('api.field.sync.push'), [
        'operations' => [
            [
                'kind' => 'pending',
                'payload' => [
                    'field_visit_id' => $visitId,
                    'title' => 'Offline pending',
                ],
            ],
            [
                'kind' => 'expense',
                'payload' => [
                    'field_visit_id' => $visitId,
                    'amount' => 15,
                    'description' => 'Sync expense',
                ],
            ],
        ],
    ])->assertOk()->assertJsonCount(2, 'results');

    withTenant(function () use ($visitId) {
        expect(FieldPending::query()->where('field_visit_id', $visitId)->count())->toBe(1);
        expect(FieldExpense::query()->where('field_visit_id', $visitId)->count())->toBe(1);
    });
});

test('API mobile dispatch calendar resume visitas por dia', function () {
    actingAsTenantUser();

    $date = now()->toDateString();

    withTenant(function () {
        $branch = Branch::query()->where('active', true)->first();
        $document = CommercialDocument::query()->create([
            'type' => CommercialDocumentType::ServiceOrder,
            'status' => 'open',
            'number' => 'OS-CAL',
            'branch_id' => $branch->id,
            'issue_date' => now()->toDateString(),
        ]);
        FieldVisit::query()->create([
            'commercial_document_id' => $document->id,
            'sequence' => 1,
            'status' => FieldVisitStatus::Scheduled->value,
            'scheduled_at' => now(),
        ]);
    });

    $this->getJson(route('api.field.mobile.dispatch.calendar', [
        'from' => $date,
        'to' => $date,
    ]))
        ->assertOk()
        ->assertJsonPath('data.0.date', $date)
        ->assertJsonPath('data.0.scheduled', 1);
});

test('API mobile dispatch cria O.S. e visita agendada', function () {
    actingAsTenantUser();

    [$partnerId, $technicianId] = withTenant(function () {
        $branch = Branch::query()->where('active', true)->firstOrFail();
        $client = Partner::query()->create([
            'legal_name' => 'Cliente Mobile OS',
            'name' => 'Cliente Mobile OS',
            'type' => 'pf',
            'is_client' => true,
            'status' => 'active',
        ]);
        PartnerAddress::query()->create([
            'partner_id' => $client->id,
            'type' => 'primary',
            'street' => 'Rua Nova Visita',
            'city' => 'Campinas',
            'state' => 'SP',
            'is_primary' => true,
        ]);
        $technician = FieldTechnician::query()->create([
            'partner_id' => Partner::query()->create([
                'legal_name' => 'Tech Create',
                'name' => 'Tech Create',
                'type' => 'pf',
                'is_employee' => true,
                'status' => 'active',
            ])->id,
            'license_active' => true,
        ]);

        return [$client->id, $technician->id];
    });

    $scheduled = now()->addHours(2)->toIso8601String();

    $this->postJson(route('api.field.mobile.dispatch.visits.store'), [
        'partner_id' => $partnerId,
        'scheduled_at' => $scheduled,
        'responsible_technician_id' => $technicianId,
    ])
        ->assertCreated()
        ->assertJsonStructure(['data' => ['id', 'status', 'service_order'], 'service_order' => ['id', 'number']]);

    withTenant(function () use ($technicianId) {
        expect(FieldVisit::query()->where('responsible_technician_id', $technicianId)->count())->toBe(1);
    });
});

test('API mobile dispatch optimize exige módulo routing', function () {
    actingAsTenantUser();

    $technicianId = withTenant(function () {
        app(TenantSettingService::class)->set(
            FieldModuleRegistry::SETTING_PREFIX.'routing',
            false,
        );

        return FieldTechnician::query()->create([
            'partner_id' => Partner::query()->create([
                'legal_name' => 'Opt Tech',
                'name' => 'Opt Tech',
                'type' => 'pf',
                'is_employee' => true,
                'status' => 'active',
            ])->id,
            'license_active' => true,
        ])->id;
    });

    $this->postJson(route('api.field.mobile.dispatch.optimize'), [
        'technician_id' => $technicianId,
        'date' => now()->toDateString(),
    ])->assertStatus(422);
});

test('API mobile dispatch optimize reordena visitas do dia', function () {
    actingAsTenantUser();

    [$technicianId, $visitA, $visitB] = withTenant(function () {
        app(TenantSettingService::class)->set(
            FieldModuleRegistry::SETTING_PREFIX.'routing',
            true,
        );

        $branch = Branch::query()->where('active', true)->first();
        $technician = FieldTechnician::query()->create([
            'partner_id' => Partner::query()->create([
                'legal_name' => 'Opt Tech 2',
                'name' => 'Opt Tech 2',
                'type' => 'pf',
                'is_employee' => true,
                'status' => 'active',
            ])->id,
            'license_active' => true,
        ]);
        $document = CommercialDocument::query()->create([
            'type' => CommercialDocumentType::ServiceOrder,
            'status' => 'open',
            'number' => 'OS-OPT',
            'branch_id' => $branch->id,
            'issue_date' => now()->toDateString(),
        ]);
        $visitA = FieldVisit::query()->create([
            'commercial_document_id' => $document->id,
            'sequence' => 9,
            'status' => FieldVisitStatus::Scheduled->value,
            'responsible_technician_id' => $technician->id,
            'scheduled_at' => now(),
            'partner_address_id' => PartnerAddress::query()->create([
                'partner_id' => Partner::query()->create([
                    'legal_name' => 'C1',
                    'name' => 'C1',
                    'type' => 'pf',
                    'is_customer' => true,
                    'status' => 'active',
                ])->id,
                'latitude' => -23.55,
                'longitude' => -46.63,
            ])->id,
        ])->id;
        $visitB = FieldVisit::query()->create([
            'commercial_document_id' => $document->id,
            'sequence' => 8,
            'status' => FieldVisitStatus::Scheduled->value,
            'responsible_technician_id' => $technician->id,
            'scheduled_at' => now(),
            'partner_address_id' => PartnerAddress::query()->create([
                'partner_id' => Partner::query()->create([
                    'legal_name' => 'C2',
                    'name' => 'C2',
                    'type' => 'pf',
                    'is_customer' => true,
                    'status' => 'active',
                ])->id,
                'latitude' => -23.56,
                'longitude' => -46.64,
            ])->id,
        ])->id;

        return [$technician->id, $visitA, $visitB];
    });

    $this->postJson(route('api.field.mobile.dispatch.optimize'), [
        'technician_id' => $technicianId,
        'date' => now()->toDateString(),
    ])
        ->assertOk()
        ->assertJsonPath('ordered_count', 2);

    withTenant(function () use ($visitA, $visitB) {
        $sequences = FieldVisit::query()->whereKey([$visitA, $visitB])->pluck('sequence')->sort()->values()->all();

        expect($sequences)->toBe([1, 2]);
    });
});

test('API mobile technicians lista colaboradores ativos', function () {
    actingAsTenantUser();

    withTenant(function () {
        $partner = Partner::query()->create([
            'legal_name' => 'Lista Tech',
            'name' => 'Lista Tech',
            'type' => 'pf',
            'is_employee' => true,
            'status' => 'active',
        ]);
        FieldTechnician::query()->create([
            'partner_id' => $partner->id,
            'license_active' => true,
        ]);
    });

    $this->getJson(route('api.field.mobile.technicians.index'))
        ->assertOk()
        ->assertJsonStructure(['data' => [['id', 'name']]]);
});

test('API visitas index filtra por technician_id no despacho', function () {
    actingAsTenantUser();

    $techA = null;
    $techB = null;

    withTenant(function () use (&$techA, &$techB) {
        $branch = Branch::query()->where('active', true)->first();
        $techA = FieldTechnician::query()->create([
            'partner_id' => Partner::query()->create([
                'legal_name' => 'Tech A',
                'name' => 'Tech A',
                'type' => 'pf',
                'is_employee' => true,
                'status' => 'active',
            ])->id,
            'license_active' => true,
        ]);
        $techB = FieldTechnician::query()->create([
            'partner_id' => Partner::query()->create([
                'legal_name' => 'Tech B',
                'name' => 'Tech B',
                'type' => 'pf',
                'is_employee' => true,
                'status' => 'active',
            ])->id,
            'license_active' => true,
        ]);
        $document = CommercialDocument::query()->create([
            'type' => CommercialDocumentType::ServiceOrder,
            'status' => 'open',
            'number' => 'OS-FILTRO-TECH',
            'branch_id' => $branch->id,
            'issue_date' => now()->toDateString(),
        ]);
        FieldVisit::query()->create([
            'commercial_document_id' => $document->id,
            'sequence' => 1,
            'status' => FieldVisitStatus::Scheduled->value,
            'responsible_technician_id' => $techA->id,
            'scheduled_at' => now(),
        ]);
        FieldVisit::query()->create([
            'commercial_document_id' => $document->id,
            'sequence' => 2,
            'status' => FieldVisitStatus::Scheduled->value,
            'responsible_technician_id' => $techB->id,
            'scheduled_at' => now(),
        ]);
    });

    $today = now()->toDateString();

    $this->getJson(route('api.field.visits.index', [
        'date' => $today,
        'tab' => 'scheduled',
        'technician_id' => $techA->id,
    ]))
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.technician_name', 'Tech A');
});

test('API mobile notifications lista alertas do membro', function () {
    $user = actingAsTenantUser();

    withTenant(function () use ($user) {
        UserNotification::query()->create([
            'tenant_member_id' => $user->id,
            'event_key' => 'field.visit.updated',
            'title' => 'Visita atualizada',
            'body' => 'Situação: en_route',
            'url' => 'locerp-field://visit/11111111-2222-3333-4444-555555555555',
        ]);
    });

    $this->getJson(route('api.field.mobile.notifications.index'))
        ->assertOk()
        ->assertJsonPath('data.0.title', 'Visita atualizada')
        ->assertJsonPath('meta.unread_count', 1);

    $this->postJson(route('api.field.mobile.notifications.mark-read'))
        ->assertOk();

    $this->getJson(route('api.field.mobile.notifications.index'))
        ->assertJsonPath('meta.unread_count', 0);
});

test('API transição para impedida persiste observações', function () {
    $user = actingAsTenantUser();

    $visitId = withTenant(function () use ($user) {
        $branch = Branch::query()->where('active', true)->first();
        $document = CommercialDocument::query()->create([
            'type' => CommercialDocumentType::ServiceOrder,
            'status' => 'open',
            'number' => 'OS-IMP-MOB',
            'branch_id' => $branch->id,
            'issue_date' => now()->toDateString(),
        ]);

        return FieldVisit::query()->create([
            'responsible_technician_id' => mobileTechnicianFor($user)->id,
            'commercial_document_id' => $document->id,
            'sequence' => 1,
            'status' => FieldVisitStatus::InProgress->value,
            'scheduled_at' => now(),
        ])->id;
    });

    $this->postJson(route('api.field.visits.transition', $visitId), [
        'status' => FieldVisitStatus::Impeded->value,
        'impediment_notes' => 'Cliente ausente no local.',
    ])->assertOk();

    withTenant(function () use ($visitId) {
        $visit = FieldVisit::query()->findOrFail($visitId);
        expect($visit->status)->toBe(FieldVisitStatus::Impeded->value);
        expect($visit->impediment_notes)->toBe('Cliente ausente no local.');
    });
});

test('API show visita inclui formulários ativos para mobile', function () {
    $user = actingAsTenantUser();

    $visitId = withTenant(function () use ($user) {
        $branch = Branch::query()->where('active', true)->first();
        $document = CommercialDocument::query()->create([
            'type' => CommercialDocumentType::ServiceOrder,
            'status' => 'open',
            'number' => 'OS-FORM-MOB',
            'branch_id' => $branch->id,
            'issue_date' => now()->toDateString(),
        ]);

        FieldFormTemplate::query()->create([
            'name' => 'Checklist mobile',
            'schema' => [['key' => 'ok', 'type' => 'boolean', 'required' => true]],
        ]);

        return FieldVisit::query()->create([
            'responsible_technician_id' => mobileTechnicianFor($user)->id,
            'commercial_document_id' => $document->id,
            'sequence' => 1,
            'status' => FieldVisitStatus::Scheduled->value,
            'scheduled_at' => now(),
        ])->id;
    });

    $this->getJson(route('api.field.visits.show', $visitId))
        ->assertOk()
        ->assertJsonPath('form_templates.0.name', 'Checklist mobile');
});

test('API assina visita com payload de assinatura', function () {
    $user = actingAsTenantUser();

    $visitId = withTenant(function () use ($user) {
        $branch = Branch::query()->where('active', true)->first();
        $technician = FieldTechnician::query()->create([
            'partner_id' => Partner::query()->create([
                'legal_name' => 'Assinatura Tech',
                'name' => 'Assinatura Tech',
                'type' => 'pf',
                'is_employee' => true,
                'status' => 'active',
            ])->id,
            'tenant_member_id' => $user->id,
            'license_active' => true,
        ]);
        $document = CommercialDocument::query()->create([
            'type' => CommercialDocumentType::ServiceOrder,
            'status' => 'open',
            'number' => 'OS-SIGN-1',
            'branch_id' => $branch->id,
            'issue_date' => now()->toDateString(),
        ]);

        return FieldVisit::query()->create([
            'commercial_document_id' => $document->id,
            'sequence' => 1,
            'status' => FieldVisitStatus::InProgress->value,
            'responsible_technician_id' => $technician->id,
            'scheduled_at' => now(),
        ])->id;
    });

    $this->postJson(route('api.field.visits.sign', $visitId), [
        'signature' => 'data:image/png;base64,iVBORw0KGgo=',
    ])->assertOk();

    withTenant(function () use ($visitId) {
        $visit = FieldVisit::query()->findOrFail($visitId);
        expect($visit->customer_signature)->not->toBeNull();
        expect($visit->signed_at)->not->toBeNull();
    });
});

test('API visita anexos lista e grava foto do colaborador responsável', function () {
    $user = actingAsTenantUser();

    $visitId = withTenant(function () use ($user) {
        $branch = Branch::query()->where('active', true)->first();
        $technician = FieldTechnician::query()->create([
            'partner_id' => Partner::query()->create([
                'legal_name' => 'Foto Tech',
                'name' => 'Foto Tech',
                'type' => 'pf',
                'is_employee' => true,
                'status' => 'active',
            ])->id,
            'tenant_member_id' => $user->id,
            'license_active' => true,
        ]);
        $document = CommercialDocument::query()->create([
            'type' => CommercialDocumentType::ServiceOrder,
            'status' => 'open',
            'number' => 'OS-FOTO',
            'branch_id' => $branch->id,
            'issue_date' => now()->toDateString(),
        ]);

        return FieldVisit::query()->create([
            'commercial_document_id' => $document->id,
            'sequence' => 1,
            'status' => FieldVisitStatus::InProgress->value,
            'responsible_technician_id' => $technician->id,
            'scheduled_at' => now(),
        ])->id;
    });

    $this->postJson(route('api.field.visits.attachments.store', $visitId), [
        'image_data' => 'data:image/jpeg;base64,/9j/4AAQ',
        'caption' => 'Antes do serviço',
    ])->assertCreated()
        ->assertJsonPath('data.caption', 'Antes do serviço');

    $this->getJson(route('api.field.visits.attachments.index', $visitId))
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.caption', 'Antes do serviço');

    $this->postJson(route('api.field.mobile.expenses.store'), [
        'field_visit_id' => $visitId,
        'amount' => 12,
        'description' => 'Despesa anexo teste',
        'receipt_image' => 'data:image/jpeg;base64,/9j/receipt-test',
    ])->assertCreated();

    $this->getJson(route('api.field.visits.expenses.index', $visitId))
        ->assertOk()
        ->assertJsonPath('data.0.description', 'Despesa anexo teste')
        ->assertJsonPath('data.0.receipt_image', 'data:image/jpeg;base64,/9j/receipt-test');

    $this->getJson(route('api.field.visits.show', $visitId), [
        'X-LocERP-Field-App' => 'manager',
    ])
        ->assertOk()
        ->assertJsonPath('execution.attachments.0.caption', 'Antes do serviço');

    withTenant(function () use ($visitId) {
        expect(FieldVisitAttachment::query()->where('field_visit_id', $visitId)->count())->toBe(1);
    });
});

test('API mobile backpack balances filtra catálogo Field na mochila', function () {
    $user = actingAsTenantUser();

    $productSku = 'MOB-CAT-'.substr(uniqid(), -5);

    withTenant(function () use ($user, $productSku) {
        app(TenantSettingService::class)->set(FieldModuleRegistry::SETTING_PREFIX.'stock', true);

        $branch = Branch::query()->where('active', true)->first();
        $partner = Partner::query()->create([
            'legal_name' => 'Mochila Saldo',
            'name' => 'Mochila Saldo',
            'type' => 'pf',
            'is_employee' => true,
            'status' => 'active',
        ]);
        $technician = FieldTechnician::query()->create([
            'partner_id' => $partner->id,
            'tenant_member_id' => $user->id,
            'license_active' => true,
        ]);
        $warehouse = Warehouse::query()->create([
            'branch_id' => $branch->id,
            'code' => 'MOCH-SALDO',
            'name' => 'Mochila saldo teste',
            'active' => true,
            'is_field_backpack' => true,
            'field_technician_id' => $technician->id,
        ]);

        $catalogProduct = Product::query()->create([
            'sku' => $productSku,
            'name' => 'Parafuso Field',
            'is_service' => false,
            'status' => 'active',
            'control_mode' => ControlMode::QuantityTracked,
            'tracks_stock' => true,
            'field_catalog' => true,
        ]);
        $otherProduct = Product::query()->create([
            'sku' => 'OUT-'.$productSku,
            'name' => 'Item ERP',
            'is_service' => false,
            'status' => 'active',
            'control_mode' => ControlMode::QuantityTracked,
            'tracks_stock' => true,
            'field_catalog' => false,
        ]);

        StockBalance::query()->create([
            'product_id' => $catalogProduct->id,
            'warehouse_id' => $warehouse->id,
            'quantity' => 5,
            'reserved_quantity' => 1,
        ]);
        StockBalance::query()->create([
            'product_id' => $otherProduct->id,
            'warehouse_id' => $warehouse->id,
            'quantity' => 99,
            'reserved_quantity' => 0,
        ]);
    });

    $this->getJson(route('api.field.mobile.backpack.balances'))
        ->assertOk()
        ->assertJsonPath('warehouse_name', 'Mochila saldo teste')
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.sku', $productSku)
        ->assertJsonPath('data.0.available', 4);
});

test('API sync push processa foto de visita enfileirada', function () {
    $user = actingAsTenantUser();

    $visitId = withTenant(function () use ($user) {
        $branch = Branch::query()->where('active', true)->first();
        $technician = FieldTechnician::query()->create([
            'partner_id' => Partner::query()->create([
                'legal_name' => 'Attach Sync',
                'name' => 'Attach Sync',
                'type' => 'pf',
                'is_employee' => true,
                'status' => 'active',
            ])->id,
            'tenant_member_id' => $user->id,
            'license_active' => true,
        ]);
        $document = CommercialDocument::query()->create([
            'type' => CommercialDocumentType::ServiceOrder,
            'status' => 'open',
            'number' => 'OS-ATT-SYNC',
            'branch_id' => $branch->id,
            'issue_date' => now()->toDateString(),
        ]);

        return FieldVisit::query()->create([
            'commercial_document_id' => $document->id,
            'sequence' => 1,
            'status' => FieldVisitStatus::InProgress->value,
            'responsible_technician_id' => $technician->id,
            'scheduled_at' => now(),
        ])->id;
    });

    $this->postJson(route('api.field.sync.push'), [
        'operations' => [
            [
                'kind' => 'attachment',
                'payload' => [
                    'field_visit_id' => $visitId,
                    'image_data' => 'data:image/jpeg;base64,/9j/sync',
                    'caption' => 'Offline',
                ],
            ],
        ],
    ])->assertOk()
        ->assertJsonPath('results.0.kind', 'attachment');

    withTenant(function () use ($visitId) {
        expect(FieldVisitAttachment::query()->where('field_visit_id', $visitId)->count())->toBe(1);
    });
});

test('API mobile productivity inclui horas em atendimento', function () {
    $user = actingAsTenantUser();

    withTenant(function () use ($user) {
        $branch = Branch::query()->where('active', true)->first();
        $technician = FieldTechnician::query()->create([
            'partner_id' => Partner::query()->create([
                'legal_name' => 'Horas Tech',
                'name' => 'Horas Tech',
                'type' => 'pf',
                'is_employee' => true,
                'status' => 'active',
            ])->id,
            'tenant_member_id' => $user->id,
            'license_active' => true,
        ]);
        $document = CommercialDocument::query()->create([
            'type' => CommercialDocumentType::ServiceOrder,
            'status' => 'open',
            'number' => 'OS-HORAS',
            'branch_id' => $branch->id,
            'issue_date' => now()->toDateString(),
        ]);
        $visit = FieldVisit::query()->create([
            'commercial_document_id' => $document->id,
            'sequence' => 1,
            'status' => FieldVisitStatus::InProgress->value,
            'responsible_technician_id' => $technician->id,
            'scheduled_at' => now(),
        ]);
        $start = now()->subHours(2);
        $onSite = FieldVisitStatusEvent::query()->create([
            'field_visit_id' => $visit->id,
            'from_status' => FieldVisitStatus::EnRoute->value,
            'to_status' => FieldVisitStatus::InProgress->value,
            'field_technician_id' => $technician->id,
        ]);
        $onSite->forceFill(['created_at' => $start, 'updated_at' => $start])->saveQuietly();
        $end = now()->subHour();
        $done = FieldVisitStatusEvent::query()->create([
            'field_visit_id' => $visit->id,
            'from_status' => FieldVisitStatus::InProgress->value,
            'to_status' => FieldVisitStatus::Completed->value,
            'field_technician_id' => $technician->id,
        ]);
        $done->forceFill(['created_at' => $end, 'updated_at' => $end])->saveQuietly();
    });

    $this->getJson(route('api.field.mobile.productivity'))
        ->assertOk()
        ->assertJsonStructure(['on_site_hours_30d', 'on_site_seconds_30d'])
        ->assertJson(fn ($json) => $json->where('on_site_seconds_30d', fn ($v) => $v >= 3500)->etc());
});

test('API mobile technicians locations retorna último ponto por colaborador', function () {
    $user = actingAsTenantUser();

    withTenant(function () use ($user) {
        $technician = FieldTechnician::query()->create([
            'partner_id' => Partner::query()->create([
                'legal_name' => 'GPS Map',
                'name' => 'GPS Map',
                'type' => 'pf',
                'is_employee' => true,
                'status' => 'active',
            ])->id,
            'tenant_member_id' => $user->id,
            'license_active' => true,
        ]);
        FieldGpsPoint::query()->create([
            'field_technician_id' => $technician->id,
            'latitude' => -23.55,
            'longitude' => -46.63,
            'recorded_at' => now()->subHours(2),
        ]);
        FieldGpsPoint::query()->create([
            'field_technician_id' => $technician->id,
            'latitude' => -23.56,
            'longitude' => -46.64,
            'recorded_at' => now()->subMinutes(10),
        ]);
    });

    $this->getJson(route('api.field.mobile.technicians.locations'))
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.latitude', -23.56)
        ->assertJsonPath('data.0.technician_name', 'GPS Map');
});

test('API visita comentários lista e cria para gestor mobile', function () {
    actingAsTenantUser();

    $visitId = withTenant(function () {
        $branch = Branch::query()->where('active', true)->first();
        $document = CommercialDocument::query()->create([
            'type' => CommercialDocumentType::ServiceOrder,
            'status' => 'open',
            'number' => 'OS-COM',
            'branch_id' => $branch->id,
            'issue_date' => now()->toDateString(),
        ]);

        return FieldVisit::query()->create([
            'commercial_document_id' => $document->id,
            'sequence' => 1,
            'status' => FieldVisitStatus::Scheduled->value,
            'scheduled_at' => now(),
        ])->id;
    });

    $this->postJson(route('api.field.visits.comments.store', $visitId), [
        'body' => 'Cliente pediu retorno à tarde.',
    ], ['X-LocERP-Field-App' => 'manager'])->assertCreated()
        ->assertJsonPath('data.body', 'Cliente pediu retorno à tarde.');

    $this->getJson(route('api.field.visits.comments.index', $visitId), ['X-LocERP-Field-App' => 'manager'])
        ->assertOk()
        ->assertJsonCount(1, 'data');

    $this->getJson(route('api.field.visits.show', $visitId), [
        'X-LocERP-Field-App' => 'manager',
    ])
        ->assertOk()
        ->assertJsonPath('execution.comments.0.body', 'Cliente pediu retorno à tarde.');
});

test('API show visita expõe completion_checklist mobile', function () {
    $user = actingAsTenantUser();

    $visitId = withTenant(function () use ($user) {
        $branch = Branch::query()->where('active', true)->first();
        $document = CommercialDocument::query()->create([
            'type' => CommercialDocumentType::ServiceOrder,
            'status' => 'open',
            'number' => 'OS-CHK',
            'branch_id' => $branch->id,
            'issue_date' => now()->toDateString(),
        ]);
        FieldFormTemplate::query()->create([
            'name' => 'Check obrigatório',
            'schema' => [
                ['key' => 'ok', 'type' => 'boolean', 'label' => 'OK', 'required' => true],
            ],
        ]);

        return FieldVisit::query()->create([
            'responsible_technician_id' => mobileTechnicianFor($user)->id,
            'commercial_document_id' => $document->id,
            'sequence' => 1,
            'status' => FieldVisitStatus::InProgress->value,
            'scheduled_at' => now(),
        ])->id;
    });

    $this->getJson(route('api.field.visits.show', $visitId))
        ->assertOk()
        ->assertJsonPath('completion_checklist.1.key', 'forms')
        ->assertJsonPath('completion_checklist.1.required', true)
        ->assertJsonPath('completion_checklist.1.done', false);
});

test('API transição para concluída bloqueia formulários obrigatórios pendentes', function () {
    $user = actingAsTenantUser();

    $visitId = withTenant(function () use ($user) {
        $branch = Branch::query()->where('active', true)->first();
        $document = CommercialDocument::query()->create([
            'type' => CommercialDocumentType::ServiceOrder,
            'status' => 'open',
            'number' => 'OS-BLOCK-COMP',
            'branch_id' => $branch->id,
            'issue_date' => now()->toDateString(),
        ]);
        FieldFormTemplate::query()->create([
            'name' => 'Obrigatório concluir',
            'schema' => [
                ['key' => 'done', 'type' => 'boolean', 'label' => 'Feito', 'required' => true],
            ],
        ]);

        return FieldVisit::query()->create([
            'responsible_technician_id' => mobileTechnicianFor($user)->id,
            'commercial_document_id' => $document->id,
            'sequence' => 1,
            'status' => FieldVisitStatus::InProgress->value,
            'scheduled_at' => now(),
        ])->id;
    });

    $this->postJson(route('api.field.visits.transition', $visitId), [
        'status' => 'completed',
    ])->assertStatus(422)
        ->assertJsonValidationErrors(['status']);
});

test('API transição en_route respeita ordem da agenda quando out of order desligado', function () {
    $user = actingAsTenantUser();

    [$firstId, $secondId] = withTenant(function () use ($user) {
        app(TenantSettingService::class)->set('field.mobile.allow_out_of_order_start', false);

        $branch = Branch::query()->where('active', true)->first();
        $technician = FieldTechnician::query()->create([
            'partner_id' => Partner::query()->create([
                'legal_name' => 'Ordem Tech',
                'name' => 'Ordem Tech',
                'type' => 'pf',
                'is_employee' => true,
                'status' => 'active',
            ])->id,
            'tenant_member_id' => $user->id,
            'license_active' => true,
        ]);
        $day = now()->startOfHour();
        $document = CommercialDocument::query()->create([
            'type' => CommercialDocumentType::ServiceOrder,
            'status' => 'open',
            'number' => 'OS-ORD-1',
            'branch_id' => $branch->id,
            'issue_date' => now()->toDateString(),
        ]);
        $first = FieldVisit::query()->create([
            'commercial_document_id' => $document->id,
            'sequence' => 1,
            'status' => FieldVisitStatus::Scheduled->value,
            'responsible_technician_id' => $technician->id,
            'scheduled_at' => $day,
        ]);
        $secondDoc = CommercialDocument::query()->create([
            'type' => CommercialDocumentType::ServiceOrder,
            'status' => 'open',
            'number' => 'OS-ORD-2',
            'branch_id' => $branch->id,
            'issue_date' => now()->toDateString(),
        ]);
        $second = FieldVisit::query()->create([
            'commercial_document_id' => $secondDoc->id,
            'sequence' => 2,
            'status' => FieldVisitStatus::Scheduled->value,
            'responsible_technician_id' => $technician->id,
            'scheduled_at' => $day->copy()->addHour(),
        ]);

        return [$first->id, $second->id];
    });

    $this->postJson(route('api.field.visits.transition', $secondId), [
        'status' => 'en_route',
    ])->assertStatus(422);

    $this->postJson(route('api.field.visits.transition', $firstId), [
        'status' => 'en_route',
    ])->assertOk();
});

test('API mobile agenda reorder exige flag tenant', function () {
    $user = actingAsTenantUser();

    $visitIds = withTenant(function () use ($user) {
        app(TenantSettingService::class)->set('field.mobile.allow_reorder_agenda', false);

        $branch = Branch::query()->where('active', true)->first();
        $technician = FieldTechnician::query()->create([
            'partner_id' => Partner::query()->create([
                'legal_name' => 'Reorder Tech',
                'name' => 'Reorder Tech',
                'type' => 'pf',
                'is_employee' => true,
                'status' => 'active',
            ])->id,
            'tenant_member_id' => $user->id,
            'license_active' => true,
        ]);
        $day = now();
        $ids = [];
        foreach (['OS-R1', 'OS-R2'] as $index => $number) {
            $document = CommercialDocument::query()->create([
                'type' => CommercialDocumentType::ServiceOrder,
                'status' => 'open',
                'number' => $number,
                'branch_id' => $branch->id,
                'issue_date' => now()->toDateString(),
            ]);
            $ids[] = FieldVisit::query()->create([
                'commercial_document_id' => $document->id,
                'sequence' => $index + 1,
                'status' => FieldVisitStatus::Scheduled->value,
                'responsible_technician_id' => $technician->id,
                'scheduled_at' => $day,
            ])->id;
        }

        return array_reverse($ids);
    });

    $this->postJson(route('api.field.mobile.agenda.reorder'), [
        'date' => now()->toDateString(),
        'visit_ids' => $visitIds,
    ])->assertStatus(422);
});

test('API tracking link gera URL pública reutilizável da O.S.', function () {
    actingAsTenantUser();

    $visitId = withTenant(function () {
        $branch = Branch::query()->where('active', true)->first();
        $document = CommercialDocument::query()->create([
            'type' => CommercialDocumentType::ServiceOrder,
            'status' => 'open',
            'number' => 'OS-TRACK-MOB',
            'branch_id' => $branch->id,
            'issue_date' => now()->toDateString(),
        ]);

        return FieldVisit::query()->create([
            'commercial_document_id' => $document->id,
            'sequence' => 1,
            'status' => FieldVisitStatus::Scheduled->value,
            'scheduled_at' => now(),
        ])->id;
    });

    $managerHeaders = ['X-LocERP-Field-App' => 'manager'];

    $first = $this->getJson(route('api.field.visits.tracking-link', $visitId), $managerHeaders)
        ->assertOk()
        ->assertJsonPath('service_order_number', 'OS-TRACK-MOB')
        ->json('url');

    expect($first)->toContain('/public/field/');

    $second = $this->getJson(route('api.field.visits.tracking-link', $visitId), $managerHeaders)
        ->assertOk()
        ->json('url');

    expect($second)->toBe($first);

    withTenant(function () {
        expect(FieldPublicLink::query()->where('purpose', 'tracking')->count())->toBe(1);
    });
});

test('API en-route share envia e-mail com link de acompanhamento', function () {
    Mail::fake();
    actingAsTenantUser();

    $visitId = withTenant(function () {
        $branch = Branch::query()->where('active', true)->first();
        $partner = Partner::query()->create([
            'legal_name' => 'Cliente GPS',
            'name' => 'Cliente GPS',
            'email' => 'cliente.gps@example.com',
            'type' => 'pf',
            'status' => 'active',
        ]);
        $address = PartnerAddress::query()->create([
            'partner_id' => $partner->id,
            'street' => 'Rua Teste',
            'city' => 'Curitiba',
            'state' => 'PR',
            'latitude' => -25.4284,
            'longitude' => -49.2733,
        ]);
        $technician = FieldTechnician::query()->create([
            'partner_id' => Partner::query()->create([
                'legal_name' => 'Tech Route',
                'name' => 'Tech Route',
                'type' => 'pf',
                'is_employee' => true,
                'status' => 'active',
            ])->id,
            'license_active' => true,
        ]);
        FieldGpsPoint::query()->create([
            'field_technician_id' => $technician->id,
            'latitude' => -25.43,
            'longitude' => -49.27,
            'recorded_at' => now(),
        ]);
        $document = CommercialDocument::query()->create([
            'type' => CommercialDocumentType::ServiceOrder,
            'status' => 'open',
            'number' => 'OS-ENROUTE',
            'branch_id' => $branch->id,
            'issue_date' => now()->toDateString(),
        ]);

        return FieldVisit::query()->create([
            'commercial_document_id' => $document->id,
            'partner_address_id' => $address->id,
            'sequence' => 1,
            'status' => FieldVisitStatus::EnRoute->value,
            'responsible_technician_id' => $technician->id,
            'scheduled_at' => now(),
        ])->id;
    });

    $this->postJson(route('api.field.visits.en-route-share', $visitId), [], [
        'X-LocERP-Field-App' => 'manager',
    ])->assertOk()
        ->assertJsonPath('sent', true)
        ->assertJsonPath('email', 'cliente.gps@example.com');

    Mail::assertSent(FieldVisitEnRouteMail::class, function (FieldVisitEnRouteMail $mail) {
        return $mail->hasTo('cliente.gps@example.com')
            && $mail->serviceOrderNumber === 'OS-ENROUTE'
            && $mail->onSite === false
            && str_contains($mail->trackingUrl, '/public/field/');
    });
});

test('API en-route share recusa cliente sem e-mail', function () {
    Mail::fake();
    actingAsTenantUser();

    $visitId = withTenant(function () {
        $branch = Branch::query()->where('active', true)->first();
        $partner = Partner::query()->create([
            'legal_name' => 'Cliente Sem Email',
            'name' => 'Cliente Sem Email',
            'type' => 'pf',
            'status' => 'active',
        ]);
        $address = PartnerAddress::query()->create([
            'partner_id' => $partner->id,
            'street' => 'Rua Sem Email',
            'city' => 'Curitiba',
            'state' => 'PR',
        ]);
        $document = CommercialDocument::query()->create([
            'type' => CommercialDocumentType::ServiceOrder,
            'status' => 'open',
            'number' => 'OS-NOMAIL',
            'branch_id' => $branch->id,
            'issue_date' => now()->toDateString(),
        ]);

        return FieldVisit::query()->create([
            'commercial_document_id' => $document->id,
            'partner_address_id' => $address->id,
            'sequence' => 1,
            'status' => FieldVisitStatus::EnRoute->value,
            'scheduled_at' => now(),
        ])->id;
    });

    $this->postJson(route('api.field.visits.en-route-share', $visitId), [], [
        'X-LocERP-Field-App' => 'manager',
    ])->assertUnprocessable()
        ->assertJsonValidationErrors(['email']);

    Mail::assertNothingSent();
});

test('API mobile tickets devolve assunto, cliente e rótulos do chamado', function () {
    actingAsTenantUser();

    withTenant(function () {
        app(TenantSettingService::class)->set(FieldModuleRegistry::SETTING_PREFIX.'service_request', true);

        $customer = Partner::query()->create([
            'legal_name' => 'Cliente Chamado',
            'name' => 'Cliente Chamado',
            'type' => 'pf',
            'is_client' => true,
            'status' => 'active',
        ]);
        $ticket = CommercialDocument::query()->create([
            'type' => CommercialDocumentType::Ticket,
            'status' => 'open',
            'number' => 'CHM-MOB-1',
            'notes' => 'A máquina não liga.',
            'metadata' => ['subject' => 'Equipamento parado'],
        ]);
        $ticket->attachParty($customer->id, 'customer');
        TicketDetail::query()->create([
            'commercial_document_id' => $ticket->id,
            'category' => 'equipment_failure',
            'priority' => 'high',
            'channel' => 'phone',
            'requester_name' => 'Maria',
            'requester_email' => 'maria@example.com',
        ]);
    });

    $this->getJson(route('api.field.mobile.tickets.index'))
        ->assertOk()
        ->assertJsonPath('data.0.number', 'CHM-MOB-1')
        ->assertJsonPath('data.0.subject', 'Equipamento parado')
        ->assertJsonPath('data.0.description', 'A máquina não liga.')
        ->assertJsonPath('data.0.customer_name', 'Cliente Chamado')
        ->assertJsonPath('data.0.status_label', 'Aberto')
        ->assertJsonPath('data.0.priority_label', 'Alta (P2)')
        ->assertJsonPath('data.0.category_label', 'Falha de equipamento')
        ->assertJsonPath('data.0.channel_label', 'Telefone');
});

test('API mobile catalog products busca nome e preço de venda', function () {
    actingAsTenantUser();

    withTenant(function () {
        Product::query()->create([
            'sku' => 'CAT-LOOKUP',
            'name' => 'Parafuso de campo',
            'unit' => 'UN',
            'sale_price' => 12.5,
            'is_service' => false,
            'status' => 'active',
            'control_mode' => ControlMode::QuantityTracked,
            'tracks_stock' => true,
            'field_catalog' => true,
        ]);
    });

    $this->getJson(route('api.field.mobile.lookups.catalog-products', ['q' => 'Parafuso']))
        ->assertOk()
        ->assertJsonPath('data.0.name', 'Parafuso de campo')
        ->assertJsonPath('data.0.sku', 'CAT-LOOKUP')
        ->assertJsonPath('data.0.unit', 'UN')
        ->assertJsonPath('data.0.sale_price', 12.5);
});

test('API mobile customers grava documento e endereço', function () {
    $user = actingAsTenantUser();

    withTenant(function () use ($user) {
        app(TenantSettingService::class)->set(FieldMobilePolicy::SETTING_KEY, array_merge(
            FieldMobilePolicy::defaults(),
            ['allow_create_customer' => true],
        ));

        if (FieldTechnician::query()->where('tenant_member_id', $user->id)->doesntExist()) {
            FieldTechnician::query()->create([
                'partner_id' => Partner::query()->create([
                    'legal_name' => 'Tech Cliente',
                    'name' => 'Tech Cliente',
                    'type' => 'pf',
                    'is_employee' => true,
                    'status' => 'active',
                ])->id,
                'tenant_member_id' => $user->id,
                'license_active' => true,
            ]);
        }
    });

    $this->postJson(route('api.field.mobile.customers.store'), [
        'type' => 'pj',
        'name' => 'Oficina Norte',
        'trade_name' => 'Oficina',
        'document' => '11.222.333/0001-81',
        'email' => 'oficina@example.com',
        'phone' => '11999990000',
        'zip_code' => '09000-000',
        'street' => 'Rua das Oficinas',
        'number' => '120',
        'complement' => 'Sala 2',
        'neighborhood' => 'Centro',
        'city' => 'Santo André',
        'state' => 'sp',
    ])->assertCreated()
        ->assertJsonPath('data.name', 'Oficina Norte');

    withTenant(function () {
        $partner = Partner::query()->where('email', 'oficina@example.com')->first();
        expect($partner)->not->toBeNull()
            ->and($partner->type)->toBe(PartnerType::Pj)
            ->and($partner->trade_name)->toBe('Oficina')
            ->and($partner->document)->toBe('11.222.333/0001-81');

        $address = PartnerAddress::query()->where('partner_id', $partner->id)->first();
        expect($address->street)->toBe('Rua das Oficinas')
            ->and($address->number)->toBe('120')
            ->and($address->complement)->toBe('Sala 2')
            ->and($address->neighborhood)->toBe('Centro')
            ->and($address->state)->toBe('SP');
    });
});

test('API mobile consulta CNPJ na Receita e devolve razão social e endereço', function () {
    actingAsTenantUser();
    IntegrationCache::repository()->forget('receitaws:11222333000181');

    Http::fake([
        'receitaws.com.br/*' => Http::response([
            'status' => 'OK',
            'nome' => 'Empresa Teste LTDA',
            'fantasia' => 'Empresa Teste',
            'email' => 'contato@teste.com',
            'telefone' => '11999999999',
            'cep' => '01310100',
            'logradouro' => 'Av Paulista',
            'numero' => '1000',
            'complemento' => 'Conj 12',
            'bairro' => 'Bela Vista',
            'municipio' => 'São Paulo',
            'uf' => 'SP',
        ]),
        'viacep.com.br/*' => Http::response([
            'logradouro' => 'Avenida Paulista',
            'bairro' => 'Bela Vista',
            'localidade' => 'São Paulo',
            'uf' => 'SP',
            'ibge' => '3550308',
        ]),
    ]);

    $this->getJson(route('api.field.mobile.lookups.cnpj', '11222333000181'))
        ->assertOk()
        ->assertJsonPath('legal_name', 'Empresa Teste LTDA')
        ->assertJsonPath('trade_name', 'Empresa Teste')
        ->assertJsonPath('email', 'contato@teste.com')
        ->assertJsonPath('address.street', 'Av Paulista')
        ->assertJsonPath('address.number', '1000')
        ->assertJsonPath('address.city', 'São Paulo')
        ->assertJsonPath('address.state', 'SP');
});

test('API mobile recusa CNPJ inválido no cadastro de cliente', function () {
    $user = actingAsTenantUser();

    withTenant(function () use ($user) {
        app(TenantSettingService::class)->set(FieldMobilePolicy::SETTING_KEY, array_merge(
            FieldMobilePolicy::defaults(),
            ['allow_create_customer' => true],
        ));

        if (FieldTechnician::query()->where('tenant_member_id', $user->id)->doesntExist()) {
            FieldTechnician::query()->create([
                'partner_id' => Partner::query()->create([
                    'legal_name' => 'Tech Cliente',
                    'name' => 'Tech Cliente',
                    'type' => 'pf',
                    'is_employee' => true,
                    'status' => 'active',
                ])->id,
                'tenant_member_id' => $user->id,
                'license_active' => true,
            ]);
        }
    });

    $this->postJson(route('api.field.mobile.customers.store'), [
        'type' => 'pj',
        'name' => 'Documento ruim',
        'document' => '12.345.678/0001-90',
    ])->assertUnprocessable()
        ->assertJsonValidationErrors(['document']);
});

/**
 * Técnico de campo vinculado ao usuário logado (o app técnico só abre visitas do próprio técnico).
 */
function mobileTechnicianFor(User $user): FieldTechnician
{
    $existing = app(FieldTechnicianResolver::class)->forUser($user);

    if ($existing !== null) {
        return $existing;
    }

    $partner = Partner::query()->create([
        'legal_name' => 'Técnico Mobile Teste',
        'name' => 'Técnico Mobile Teste',
        'type' => 'pf',
        'is_employee' => true,
        'status' => 'active',
    ]);

    return FieldTechnician::query()->create([
        'partner_id' => $partner->id,
        'tenant_member_id' => $user->id,
        'license_active' => true,
    ]);
}
