<?php

use App\Enums\CommercialDocumentType;
use App\Enums\FieldVisitStatus;
use App\Models\Branch;
use App\Models\CommercialDocument;
use App\Models\FieldTechnician;
use App\Models\FieldVisit;
use App\Models\Partner;
use App\Models\UserNotification;
use App\Services\Field\FieldPushNotificationService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Support\Facades\Http;

require_once __DIR__.'/../../Helpers/TenantHelpers.php';

beforeEach(function () {
    $this->seed(DatabaseSeeder::class);
});

test('FCM não é chamado sem server key configurada', function () {
    Http::fake();

    withTenant(function () {
        config(['services.fcm.server_key' => null]);

        $partner = Partner::query()->create([
            'legal_name' => 'Push Tech',
            'name' => 'Push Tech',
            'type' => 'pf',
            'is_employee' => true,
            'status' => 'active',
        ]);

        $technician = FieldTechnician::query()->create([
            'partner_id' => $partner->id,
            'license_active' => true,
            'device_push_token' => 'token-test',
        ]);

        app(FieldPushNotificationService::class)->notifyTechnician($technician, 'Teste', 'Corpo');
    });

    Http::assertNothingSent();
});

test('FCM envia payload quando server key existe', function () {
    Http::fake(['fcm.googleapis.com/*' => Http::response(['success' => 1], 200)]);

    withTenant(function () {
        config(['services.fcm.server_key' => 'test-server-key']);

        $partner = Partner::query()->create([
            'legal_name' => 'Push Tech 2',
            'name' => 'Push Tech 2',
            'type' => 'pf',
            'is_employee' => true,
            'status' => 'active',
        ]);

        $technician = FieldTechnician::query()->create([
            'partner_id' => $partner->id,
            'license_active' => true,
            'device_push_token' => 'device-token-abc',
        ]);

        app(FieldPushNotificationService::class)->notifyTechnician($technician, 'Visita', 'Agendada', ['visit_id' => '1']);
    });

    Http::assertSentCount(1);
});

test('API patch dispatch grava in-app para colaborador reassignado', function () {
    Http::fake();

    $user = actingAsTenantUser();

    $visitId = null;
    $techB = null;

    withTenant(function () use ($user, &$visitId, &$techB) {
        $branch = Branch::query()->where('active', true)->first();
        $techA = FieldTechnician::query()->create([
            'partner_id' => Partner::query()->create([
                'legal_name' => 'Push A',
                'name' => 'Push A',
                'type' => 'pf',
                'is_employee' => true,
                'status' => 'active',
            ])->id,
            'license_active' => true,
        ]);
        $techB = FieldTechnician::query()->create([
            'partner_id' => Partner::query()->create([
                'legal_name' => 'Push B',
                'name' => 'Push B',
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
            'number' => 'OS-PUSH-ASSIGN',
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

    withTenant(function () use ($user) {
        expect(UserNotification::query()->where('tenant_member_id', $user->id)->count())->toBe(1);
        expect(UserNotification::query()->first()?->title)->toBe('Nova visita atribuída');
    });
});

test('visita atualizada grava a situação traduzida e o link da visita', function () {
    Http::fake();

    $user = actingAsTenantUser();

    withTenant(function () use ($user) {
        $partner = Partner::query()->create([
            'legal_name' => 'Status Tech',
            'name' => 'Status Tech',
            'type' => 'pf',
            'is_employee' => true,
            'status' => 'active',
        ]);

        $technician = FieldTechnician::query()->create([
            'partner_id' => $partner->id,
            'tenant_member_id' => $user->id,
            'license_active' => true,
        ]);

        $branch = Branch::query()->where('active', true)->first();
        $document = CommercialDocument::query()->create([
            'type' => CommercialDocumentType::ServiceOrder,
            'status' => 'open',
            'number' => 'OS-PUSH-STATUS',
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

        app(FieldPushNotificationService::class)->notifyVisitUpdated($visit);

        $notification = UserNotification::query()->where('tenant_member_id', $user->id)->first();
        expect($notification)->not->toBeNull()
            ->and($notification->body)->toBe('Situação: Em andamento')
            ->and($notification->url)->toBe('locerp-field://visit/'.$visit->id);
    });
});

test('notifyTechnician grava notificação in-app quando há tenant_member_id', function () {
    Http::fake();

    $user = actingAsTenantUser();

    withTenant(function () use ($user) {
        config(['services.fcm.server_key' => null]);

        $partner = Partner::query()->create([
            'legal_name' => 'InApp Tech',
            'name' => 'InApp Tech',
            'type' => 'pf',
            'is_employee' => true,
            'status' => 'active',
        ]);

        $technician = FieldTechnician::query()->create([
            'partner_id' => $partner->id,
            'tenant_member_id' => $user->id,
            'license_active' => true,
        ]);

        app(FieldPushNotificationService::class)->notifyTechnician(
            $technician,
            'Visita atualizada',
            'Situação: scheduled',
            ['type' => 'field.visit.updated', 'visit_id' => 'aaaaaaaa-bbbb-cccc-dddd-eeeeeeeeeeee'],
        );

        expect(UserNotification::query()->where('tenant_member_id', $user->id)->count())->toBe(1);
        expect(UserNotification::query()->first()?->url)->toBe('locerp-field://visit/aaaaaaaa-bbbb-cccc-dddd-eeeeeeeeeeee');
    });
});

test('Expo Push envia quando token é ExponentPushToken', function () {
    Http::fake(['exp.host/*' => Http::response(['data' => ['status' => 'ok']], 200)]);

    withTenant(function () {
        config(['services.fcm.server_key' => null]);

        $partner = Partner::query()->create([
            'legal_name' => 'Expo Tech',
            'name' => 'Expo Tech',
            'type' => 'pf',
            'is_employee' => true,
            'status' => 'active',
        ]);

        $technician = FieldTechnician::query()->create([
            'partner_id' => $partner->id,
            'license_active' => true,
            'device_push_token' => 'ExponentPushToken[test-expo-token]',
        ]);

        app(FieldPushNotificationService::class)->notifyTechnician($technician, 'Campo', 'Nova visita');
    });

    Http::assertSentCount(1);
});
