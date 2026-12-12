<?php

use App\Enums\EntityType;
use App\Enums\FinancialTitleType;
use App\Models\FinancialSettlement;
use App\Models\FinancialTitle;
use App\Models\FormRequiredField;
use App\Models\Partner;
use Database\Seeders\DatabaseSeeder;

require_once __DIR__.'/../../Helpers/TenantHelpers.php';

beforeEach(function () {
    $this->seed(DatabaseSeeder::class);
});

test('título a receber exige campo extra configurado pelo tenant', function () {
    actingAsTenantUser();

    withTenant(function () {
        FormRequiredField::query()->create([
            'entity_type' => EntityType::FinancialTitle,
            'scope' => 'receivable',
            'field_key' => 'partner_id',
        ]);
    });

    $this->post(route('financial.titles.store'), [
        'type' => FinancialTitleType::Receivable->value,
        'amount' => 100,
        'due_date' => now()->addDays(7)->toDateString(),
    ])->assertSessionHasErrors('partner_id');

    $partnerId = withTenant(fn () => Partner::query()->value('id'));

    $this->post(route('financial.titles.store'), [
        'type' => FinancialTitleType::Receivable->value,
        'partner_id' => $partnerId,
        'amount' => 100,
        'due_date' => now()->addDays(7)->toDateString(),
    ])->assertRedirect();
});

test('amount e due_date permanecem obrigatórios sem configuração extra', function () {
    actingAsTenantUser();

    $this->post(route('financial.titles.store'), [
        'type' => FinancialTitleType::Receivable->value,
        'description' => 'Sem valor e vencimento',
    ])->assertSessionHasErrors(['amount', 'due_date']);
});

test('formulário de título expõe requiredFields resolvidos', function () {
    actingAsTenantUser();

    withTenant(function () {
        FormRequiredField::query()->create([
            'entity_type' => EntityType::FinancialTitle,
            'scope' => 'receivable',
            'field_key' => 'chart_of_account_id',
        ]);
    });

    $response = $this->get(route('financial.titles.receivable', ['_modal' => 'create']));

    $response->assertOk();

    $requiredFields = $response->original->getData()['page']['props']['createFormProps']['requiredFields'];

    expect($requiredFields)->toContain('amount')
        ->and($requiredFields)->toContain('due_date')
        ->and($requiredFields)->toContain('chart_of_account_id');
});

test('configurações de receber e pagar permanecem isoladas', function () {
    actingAsTenantUser();

    $this->put(route('settings.form-required-fields.update'), [
        'entity_type' => EntityType::FinancialTitle->value,
        'scope' => 'receivable',
        'fields' => ['partner_id'],
    ])->assertRedirect();

    $this->put(route('settings.form-required-fields.update'), [
        'entity_type' => EntityType::FinancialTitle->value,
        'scope' => 'payable',
        'fields' => ['payment_method_id'],
    ])->assertRedirect();

    withTenant(function () {
        expect(FormRequiredField::query()->where('scope', 'receivable')->pluck('field_key')->all())
            ->toBe(['partner_id'])
            ->and(FormRequiredField::query()->where('scope', 'payable')->pluck('field_key')->all())
            ->toBe(['payment_method_id']);
    });
});

test('create de contas a pagar expõe defaults.type payable', function () {
    actingAsTenantUser();

    $response = $this->get(route('financial.titles.payable', ['_modal' => 'create']));

    $response->assertOk();

    $props = $response->original->getData()['page']['props']['createFormProps'];
    $defaults = $props['defaults'];

    expect($defaults['type'] ?? null)->toBe(FinancialTitleType::Payable->value)
        ->and($props['partners'])->not->toBeEmpty();
});

test('store de contas a pagar cria título payable', function () {
    actingAsTenantUser();

    $partnerId = withTenant(fn () => Partner::query()->value('id'));

    $this->post(route('financial.titles.store'), [
        'type' => FinancialTitleType::Payable->value,
        'partner_id' => $partnerId,
        'description' => 'Audit R132 CP create',
        'amount' => 150,
        'due_date' => now()->toDateString(),
    ])->assertRedirect();

    withTenant(function () {
        expect(FinancialTitle::query()
            ->where('description', 'Audit R132 CP create')
            ->where('type', FinancialTitleType::Payable->value)
            ->exists())->toBeTrue();
    });
});

test('duplicar título sem parceiro torna parceiro opcional no formulário e no store', function () {
    actingAsTenantUser();

    withTenant(function () {
        FormRequiredField::query()->create([
            'entity_type' => EntityType::FinancialTitle,
            'scope' => 'receivable',
            'field_key' => 'partner_id',
        ]);
    });

    $source = withTenant(fn () => FinancialTitle::query()->create([
        'type' => FinancialTitleType::Receivable->value,
        'status' => 'open',
        'description' => 'Abertura de caixa',
        'amount' => 100,
        'due_date' => now()->addDays(3)->toDateString(),
        'partner_id' => null,
    ]));

    $response = $this->get(route('financial.titles.receivable', [
        '_modal' => 'duplicate',
        '_record' => $source->id,
    ]));

    $response->assertOk();

    $modalProps = $response->original->getData()['page']['props']['modalProps'];

    expect($modalProps['duplicatePartnerOptional'] ?? false)->toBeTrue()
        ->and($modalProps['requiredFields'])->not->toContain('partner_id');

    $this->post(route('financial.titles.store'), [
        'type' => FinancialTitleType::Receivable->value,
        'description' => 'Abertura de caixa (cópia)',
        'amount' => 100,
        'due_date' => now()->addDays(3)->toDateString(),
        'duplicate_source_id' => $source->id,
    ])->assertRedirect();

    withTenant(function () {
        expect(FinancialTitle::query()
            ->where('description', 'Abertura de caixa (cópia)')
            ->whereNull('partner_id')
            ->exists())->toBeTrue();
    });
});

test('listagem de títulos expõe settlements_count para regras de cancelamento na UI', function () {
    actingAsTenantUser();

    $title = withTenant(fn () => FinancialTitle::query()->create([
        'type' => FinancialTitleType::Receivable->value,
        'status' => 'open',
        'description' => 'Com baixa histórica',
        'amount' => 120,
        'due_date' => now()->addDays(4)->toDateString(),
    ]));

    withTenant(fn () => FinancialSettlement::query()->create([
        'financial_title_id' => $title->id,
        'amount' => 120,
        'settled_at' => now(),
    ]));

    $response = $this->get(route('financial.titles.receivable'));

    $response->assertOk();

    $items = collect($response->original->getData()['page']['props']['items']['data']);
    $listed = $items->firstWhere('id', $title->id);

    expect($listed)->not->toBeNull()
        ->and($listed['settlements_count'] ?? null)->toBe(1);
});
