<?php

use App\Enums\EntityType;
use App\Enums\FormRequiredScope;
use App\Models\FormFieldDefault;
use App\Models\Partner;
use App\Models\PartnerOrigin;
use App\Models\Role;
use App\Services\Form\FormFieldDefaultService;
use App\Services\Partner\PartnerService;
use Database\Seeders\DatabaseSeeder;

require_once __DIR__.'/../Helpers/TenantHelpers.php';

beforeEach(function () {
    $this->seed(DatabaseSeeder::class);
});

test('usuário autenticado pode acessar valores padrão de cadastro', function () {
    actingAsTenantUser();

    $this->get(route('settings.form-field-defaults.index'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Settings/FormFieldDefaults/Index')
            ->has('fields')
            ->has('partnerScopes')
            ->where('entityType', 'partner')
        );
});

test('tenant pode salvar valores padrão por papel e tipo de pessoa', function () {
    actingAsTenantUser();

    $this->put(route('settings.form-field-defaults.update'), [
        'entity_type' => EntityType::Partner->value,
        'scope' => 'clients',
        'entries' => [
            ['field_key' => 'ind_final', 'audience' => 'pf', 'value' => true],
        ],
    ])->assertRedirect(route('settings.form-field-defaults.index', [
        'entity' => 'partner',
        'scope' => 'clients',
    ]));

    withTenant(function () {
        $row = FormFieldDefault::query()
            ->where('entity_type', EntityType::Partner)
            ->where('scope', 'clients')
            ->where('field_key', 'ind_final')
            ->where('audience', 'pf')
            ->first();

        expect($row)->not->toBeNull()
            ->and($row->value)->toBe(['v' => true]);
    });
});

test('configuração rejeita campo oculto no papel', function () {
    actingAsTenantUser();

    $this->put(route('settings.form-field-defaults.update'), [
        'entity_type' => EntityType::Partner->value,
        'scope' => 'leads',
        'entries' => [
            ['field_key' => 'ind_final', 'audience' => 'pf', 'value' => true],
        ],
    ])->assertSessionHasErrors('entries.0.field_key');
});

test('escopos de parceiro permanecem isolados', function () {
    actingAsTenantUser();

    $this->put(route('settings.form-field-defaults.update'), [
        'entity_type' => EntityType::Partner->value,
        'scope' => 'clients',
        'entries' => [
            ['field_key' => 'ind_final', 'audience' => 'pf', 'value' => true],
        ],
    ])->assertRedirect();

    $this->put(route('settings.form-field-defaults.update'), [
        'entity_type' => EntityType::Partner->value,
        'scope' => 'suppliers',
        'entries' => [
            ['field_key' => 'icms_taxpayer_type', 'audience' => 'pj', 'value' => 'isento'],
        ],
    ])->assertRedirect();

    withTenant(function () {
        expect(FormFieldDefault::query()->where('scope', 'clients')->pluck('field_key')->all())
            ->toBe(['ind_final'])
            ->and(FormFieldDefault::query()->where('scope', 'suppliers')->pluck('field_key')->all())
            ->toBe(['icms_taxpayer_type']);
    });
});

test('resolved descarta FK de origem excluída', function () {
    actingAsTenantUser();

    withTenant(function () {
        $origin = PartnerOrigin::query()->create([
            'name' => 'Origem teste defaults',
            'active' => true,
        ]);

        app(FormFieldDefaultService::class)->sync(
            EntityType::Partner,
            FormRequiredScope::Clients,
            [
                ['field_key' => 'partner_origin_id', 'audience' => 'pf', 'value' => $origin->id],
            ],
        );

        $origin->delete();

        $resolved = app(FormFieldDefaultService::class)->resolvedForPartnerCreate(FormRequiredScope::Clients);
        expect($resolved['byAudience']['pf']['partner_origin_id'] ?? null)->toBeNull();
    });
});

test('perfil customizado persiste permissão de visualizar valores padrão', function () {
    actingAsTenantUser();

    withTenant(function () {
        $role = Role::query()->create([
            'name' => 'custom-defaults-test',
            'label' => 'Custom defaults',
            'guard_name' => 'web',
        ]);

        $role->syncPermissions(['settings.form_field_defaults.view']);

        expect($role->fresh()->permissions->pluck('name')->all())
            ->toContain('settings.form_field_defaults.view');
    });
});

test('create de parceiro aplica default ausente no payload', function () {
    actingAsTenantUser();

    withTenant(function () {
        app(FormFieldDefaultService::class)->sync(
            EntityType::Partner,
            FormRequiredScope::Clients,
            [
                ['field_key' => 'ind_final', 'audience' => 'pf', 'value' => true],
            ],
        );

        $partner = app(PartnerService::class)->create([
            'type' => 'pf',
            'is_client' => true,
            'legal_name' => 'Cliente PF Default',
            'status' => 'active',
        ]);

        expect($partner->ind_final)->toBeTrue();

        Partner::query()->whereKey($partner->id)->forceDelete();
    });
});

test('props do create de clientes incluem formDefaults resolvidos', function () {
    actingAsTenantUser();

    withTenant(function () {
        app(FormFieldDefaultService::class)->sync(
            EntityType::Partner,
            FormRequiredScope::Clients,
            [
                ['field_key' => 'ind_final', 'audience' => 'pf', 'value' => true],
            ],
        );
    });

    $this->get(route('partners.clients.index'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->has('partnerFormProps.formDefaults.byAudience.pf.ind_final')
            ->where('partnerFormProps.formDefaults.byAudience.pf.ind_final', true)
        );
});
