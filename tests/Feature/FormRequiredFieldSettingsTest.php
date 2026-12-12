<?php

use App\Enums\EntityType;
use App\Enums\FormRequiredScope;
use App\Models\FormRequiredField;
use App\Services\Form\FormRequiredFieldService;
use Database\Seeders\DatabaseSeeder;

require_once __DIR__.'/../Helpers/TenantHelpers.php';

beforeEach(function () {
    $this->seed(DatabaseSeeder::class);
});

test('usuário autenticado pode acessar configuração de campos obrigatórios', function () {
    actingAsTenantUser();

    $this->get(route('settings.form-required-fields.index'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Settings/FormRequiredFields/Index')
            ->has('fields')
            ->has('partnerScopes')
            ->where('entityType', 'partner')
        );
});

test('tenant pode salvar campos extras obrigatórios para títulos financeiros', function () {
    actingAsTenantUser();

    $this->put(route('settings.form-required-fields.update'), [
        'entity_type' => EntityType::FinancialTitle->value,
        'scope' => 'receivable',
        'fields' => ['description', 'partner_id'],
    ])->assertRedirect(route('settings.form-required-fields.index', [
        'entity' => EntityType::FinancialTitle->value,
        'scope' => 'receivable',
    ]));

    withTenant(function () {
        $keys = FormRequiredField::query()
            ->where('entity_type', EntityType::FinancialTitle)
            ->where('scope', 'receivable')
            ->pluck('field_key')
            ->sort()
            ->values()
            ->all();

        expect($keys)->toBe(['description', 'partner_id']);
    });
});

test('usuário autenticado pode acessar configuração financeira de campos obrigatórios', function () {
    actingAsTenantUser();

    $this->get(route('settings.form-required-fields.index', [
        'entity' => EntityType::FinancialTitle->value,
        'scope' => 'receivable',
    ]))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Settings/FormRequiredFields/Index')
            ->where('entityType', 'financial_title')
            ->where('scope', 'receivable')
            ->has('financialTitleScopes')
            ->has('fields')
        );
});

test('tenant pode salvar campos extras obrigatórios por papel', function () {
    actingAsTenantUser();

    $this->put(route('settings.form-required-fields.update'), [
        'entity_type' => EntityType::Partner->value,
        'scope' => 'clients',
        'fields' => ['email', 'phone'],
    ])->assertRedirect(route('settings.form-required-fields.index', [
        'entity' => 'partner',
        'scope' => 'clients',
    ]));

    withTenant(function () {
        $keys = FormRequiredField::query()
            ->where('entity_type', EntityType::Partner)
            ->where('scope', 'clients')
            ->pluck('field_key')
            ->sort()
            ->values()
            ->all();

        expect($keys)->toBe(['email', 'phone']);
    });
});

test('configuração rejeita campos bloqueados ou ocultos no papel', function () {
    actingAsTenantUser();

    $this->put(route('settings.form-required-fields.update'), [
        'entity_type' => EntityType::Partner->value,
        'scope' => 'leads',
        'fields' => ['document'],
    ])->assertSessionHasErrors('fields.0');
});

test('configurações de papéis diferentes permanecem isoladas', function () {
    actingAsTenantUser();

    $this->put(route('settings.form-required-fields.update'), [
        'entity_type' => EntityType::Partner->value,
        'scope' => 'clients',
        'fields' => ['email'],
    ])->assertRedirect();

    $this->put(route('settings.form-required-fields.update'), [
        'entity_type' => EntityType::Partner->value,
        'scope' => 'leads',
        'fields' => ['phone'],
    ])->assertRedirect();

    withTenant(function () {
        expect(FormRequiredField::query()->where('scope', 'clients')->pluck('field_key')->all())
            ->toBe(['email'])
            ->and(FormRequiredField::query()->where('scope', 'leads')->pluck('field_key')->all())
            ->toBe(['phone']);
    });
});

test('resolvedMeta retorna metadados dos campos obrigatórios resolvidos', function () {
    actingAsTenantUser();

    withTenant(function () {
        $service = app(FormRequiredFieldService::class);
        $meta = $service->resolvedMeta(EntityType::Product, FormRequiredScope::Product);

        expect($meta)->not->toBeEmpty();

        $first = $meta[0];
        expect($first)->toHaveKeys(['key', 'label', 'group', 'groupLabel', 'lock', 'required', 'configurable']);
        expect(collect($meta)->pluck('key')->all())->toContain('name', 'control_mode');
    });
});
