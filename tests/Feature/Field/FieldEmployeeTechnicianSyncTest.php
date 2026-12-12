<?php

use App\Models\FieldTechnician;
use App\Models\Partner;
use App\Models\TenantMember;
use App\Models\Warehouse;
use App\Services\Field\FieldModuleRegistry;
use App\Services\Organization\TenantSettingService;
use Database\Seeders\DatabaseSeeder;

require_once __DIR__.'/../../Helpers/TenantHelpers.php';

beforeEach(function () {
    $this->seed(DatabaseSeeder::class);
});

test('funcionário pode ser marcado como técnico de campo no cadastro de employees', function () {
    actingAsTenantUser();

    $memberId = withTenant(fn () => TenantMember::query()->where('is_active', true)->value('id'));
    expect($memberId)->not->toBeNull();

    $response = $this->post(route('partners.employees.store'), [
        'type' => 'pf',
        'legal_name' => 'Técnico Unificado Teste',
        'document' => '52998224725',
        'email' => 'tecnico-unificado@test.local',
        'phone' => '(11) 98888-7777',
        'is_field_technician' => true,
        'field_technician' => [
            'tenant_member_id' => $memberId,
            'license_active' => true,
        ],
    ]);

    $response->assertRedirect(route('partners.employees.index'));

    withTenant(function () {
        $partner = Partner::query()->where('email', 'tecnico-unificado@test.local')->first();
        expect($partner)->not->toBeNull()
            ->and($partner->is_employee)->toBeTrue();

        $technician = FieldTechnician::query()->where('partner_id', $partner->id)->first();
        expect($technician)->not->toBeNull()
            ->and($technician->license_active)->toBeTrue()
            ->and($technician->archived_at)->toBeNull();
    });
});

test('criar técnico com módulo estoque provisiona depósito mochila', function () {
    actingAsTenantUser();

    withTenant(fn () => app(TenantSettingService::class)->set(FieldModuleRegistry::SETTING_PREFIX.'stock', true));

    $memberId = withTenant(fn () => TenantMember::query()->where('is_active', true)->value('id'));
    expect($memberId)->not->toBeNull();

    $this->post(route('partners.employees.store'), [
        'type' => 'pf',
        'legal_name' => 'Técnico Com Mochila',
        'document' => '39053344705',
        'email' => 'tecnico-mochila@test.local',
        'phone' => '(11) 97777-6666',
        'is_field_technician' => true,
        'field_technician' => [
            'tenant_member_id' => $memberId,
            'license_active' => true,
        ],
    ])->assertRedirect(route('partners.employees.index'));

    withTenant(function () {
        $technician = FieldTechnician::query()->whereHas('partner', fn ($q) => $q->where('email', 'tecnico-mochila@test.local'))->first();
        expect($technician)->not->toBeNull();

        $backpack = Warehouse::query()
            ->where('is_field_backpack', true)
            ->where('field_technician_id', $technician->id)
            ->first();

        expect($backpack)->not->toBeNull()
            ->and($backpack->active)->toBeTrue();
    });
});

test('desmarcar técnico inativa registro field_technicians', function () {
    actingAsTenantUser();

    $partnerId = withTenant(function () {
        $partner = Partner::query()->where('is_employee', true)->first()
            ?? Partner::query()->create([
                'legal_name' => 'Func Field Sync',
                'name' => 'Func Field Sync',
                'type' => 'pf',
                'document' => '39053344705',
                'is_employee' => true,
                'status' => 'active',
            ]);

        FieldTechnician::query()->updateOrCreate(
            ['partner_id' => $partner->id],
            ['license_active' => true],
        );

        return $partner->id;
    });

    $payload = withTenant(function () use ($partnerId) {
        $partner = Partner::query()->findOrFail($partnerId);

        return [
            'type' => 'pf',
            'legal_name' => $partner->legal_name ?? $partner->name,
            'document' => $partner->document,
            'email' => $partner->email ?? 'func-field@test.local',
            'phone' => $partner->phone ?? '(11) 99999-9999',
        ];
    });

    $response = $this->put(route('partners.employees.update', $partnerId), [
        ...$payload,
        'is_field_technician' => false,
        'field_technician' => [
            'license_active' => false,
        ],
    ]);

    $response->assertRedirect(route('partners.employees.index'));

    withTenant(function () use ($partnerId) {
        $technician = FieldTechnician::query()->where('partner_id', $partnerId)->first();
        expect($technician)->not->toBeNull()
            ->and($technician->archived_at)->not->toBeNull()
            ->and($technician->license_active)->toBeFalse();
    });
});
