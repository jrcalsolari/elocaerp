<?php

use App\Enums\EntityType;
use App\Enums\FinancialTitleType;
use App\Enums\FormRequiredScope;
use App\Models\CustomFieldDefinition;
use App\Models\FinancialTitle;
use App\Models\Partner;
use Database\Seeders\DatabaseSeeder;

require_once __DIR__.'/../../Helpers/TenantHelpers.php';

beforeEach(function () {
    $this->seed(DatabaseSeeder::class);
});

test('formulário de conta a receber expõe apenas campos extras do escopo receivable', function () {
    actingAsTenantUser();

    withTenant(function () {
        CustomFieldDefinition::query()->create([
            'entity_type' => EntityType::FinancialTitle,
            'scope' => FormRequiredScope::Receivable,
            'key' => 'numero_nf',
            'label' => 'Número NF',
            'type' => 'text',
            'active' => true,
        ]);

        CustomFieldDefinition::query()->create([
            'entity_type' => EntityType::FinancialTitle,
            'scope' => FormRequiredScope::Payable,
            'key' => 'codigo_barras',
            'label' => 'Código de barras',
            'type' => 'text',
            'active' => true,
        ]);
    });

    $response = $this->get(route('financial.titles.receivable', ['_modal' => 'create']));

    $response->assertOk();

    $definitions = $response->original->getData()['page']['props']['createFormProps']['customFieldDefinitions'];
    $keys = collect($definitions)->pluck('key')->all();

    expect($keys)->toContain('numero_nf')
        ->and($keys)->not->toContain('codigo_barras');
});

test('criar título a receber persiste campos extras', function () {
    actingAsTenantUser();

    withTenant(function () {
        CustomFieldDefinition::query()->create([
            'entity_type' => EntityType::FinancialTitle,
            'scope' => FormRequiredScope::Receivable,
            'key' => 'numero_nf',
            'label' => 'Número NF',
            'type' => 'text',
            'active' => true,
        ]);
    });

    $partnerId = withTenant(fn () => Partner::query()->value('id'));

    $this->post(route('financial.titles.store'), [
        'type' => FinancialTitleType::Receivable->value,
        'partner_id' => $partnerId,
        'amount' => 250,
        'due_date' => now()->addDays(10)->toDateString(),
        'custom_fields' => ['numero_nf' => 'NF-123'],
    ])->assertRedirect();

    withTenant(function () {
        $title = FinancialTitle::query()->where('amount', 250)->latest()->first();

        expect($title)->not->toBeNull()
            ->and($title->custom_fields)->toMatchArray(['numero_nf' => 'NF-123']);
    });
});

test('atualizar título persiste campos extras sem apagar chaves existentes', function () {
    actingAsTenantUser();

    withTenant(function () {
        CustomFieldDefinition::query()->create([
            'entity_type' => EntityType::FinancialTitle,
            'scope' => FormRequiredScope::Receivable,
            'key' => 'numero_nf',
            'label' => 'Número NF',
            'type' => 'text',
            'active' => true,
        ]);

        CustomFieldDefinition::query()->create([
            'entity_type' => EntityType::FinancialTitle,
            'scope' => FormRequiredScope::Receivable,
            'key' => 'centro_negocio',
            'label' => 'Centro de negócio',
            'type' => 'text',
            'active' => true,
        ]);
    });

    $partnerId = withTenant(fn () => Partner::query()->value('id'));

    $this->post(route('financial.titles.store'), [
        'type' => FinancialTitleType::Receivable->value,
        'partner_id' => $partnerId,
        'amount' => 300,
        'due_date' => now()->addDays(10)->toDateString(),
        'custom_fields' => ['numero_nf' => 'NF-999'],
    ])->assertRedirect();

    $title = withTenant(fn () => FinancialTitle::query()->where('amount', 300)->latest()->first());

    $this->put(route('financial.titles.update', $title), [
        'partner_id' => $partnerId,
        'amount' => 300,
        'due_date' => now()->addDays(10)->toDateString(),
        'custom_fields' => ['centro_negocio' => 'Locação'],
    ])->assertRedirect();

    withTenant(function () use ($title) {
        expect($title->fresh()->custom_fields)->toMatchArray([
            'numero_nf' => 'NF-999',
            'centro_negocio' => 'Locação',
        ]);
    });
});
