<?php

use App\Models\TaxGroup;
use Database\Seeders\DatabaseSeeder;

require_once __DIR__.'/../Helpers/TenantHelpers.php';

beforeEach(function () {
    $this->seed(DatabaseSeeder::class);
});

test('usuário autenticado pode listar grupos tributários', function () {
    actingAsTenantUser();

    $response = $this->get(route('fiscal.tax-groups.index'));

    $response->assertOk();
    $response->assertInertia(fn ($page) => $page->component('Fiscal/TaxGroups/Index'));
});

test('usuário autenticado pode criar grupo tributário', function () {
    actingAsTenantUser();

    $response = $this->post(route('fiscal.tax-groups.store'), [
        'name' => 'Grupo Teste ICMS',
        'active' => true,
    ]);

    $response->assertRedirect();
    $response->assertSessionHasNoErrors();
    withTenant(fn () => expect(TaxGroup::query()->where('name', 'Grupo Teste ICMS')->exists())->toBeTrue());
});

test('criação de grupo tributário persiste regras fiscais', function () {
    actingAsTenantUser();

    $response = $this->post(route('fiscal.tax-groups.store'), [
        'name' => 'Grupo com ICMS',
        'description' => 'Cadastro completo',
        'active' => true,
        'is_default' => false,
        'icms' => ['cst' => '00', 'origin' => '0', 'rate_percent' => 18],
        'ipi' => ['cst' => '53', 'calculation_type' => 'percentual', 'rate_percent' => 0],
    ]);

    $response->assertRedirect(route('fiscal.tax-groups.index'));
    $response->assertSessionHasNoErrors();

    withTenant(function () {
        $group = TaxGroup::query()->where('name', 'Grupo com ICMS')->with(['icmsRules', 'ipiRule'])->firstOrFail();
        expect($group->icmsRules->firstWhere('rule_scope', 'default')?->cst)->toBe('00');
        expect((float) $group->icmsRules->firstWhere('rule_scope', 'default')?->rate_percent)->toBe(18.0);
        expect($group->ipiRule?->cst)->toBe('53');
    });
});

test('regra por UF em branco não é gravada e a alíquota preenchida prevalece', function () {
    actingAsTenantUser();

    $this->post(route('fiscal.tax-groups.store'), [
        'name' => 'Grupo cadeia ICMS',
        'active' => true,
        'icms' => ['cst' => '00', 'rate_percent' => 18],
        'state_rules' => [
            ['state_code' => 'SP', 'cst' => '', 'rate_percent' => ''],
            ['state_code' => 'RJ', 'cst' => '00', 'rate_percent' => 12],
        ],
    ])->assertRedirect(route('fiscal.tax-groups.index'))->assertSessionHasNoErrors();

    withTenant(function () {
        $group = TaxGroup::query()->where('name', 'Grupo cadeia ICMS')->with('icmsRules')->firstOrFail();
        $default = $group->icmsRules->firstWhere('rule_scope', 'default');
        $states = $group->icmsRules->where('rule_scope', 'state');

        expect((float) $default?->rate_percent)->toBe(18.0);
        expect($states)->toHaveCount(1);
        expect($states->first()?->state_code)->toBe('RJ');
        expect((float) $states->first()?->rate_percent)->toBe(12.0);
    });
});

test('atualização do grupo tributário persiste dados e regras', function () {
    actingAsTenantUser();

    $taxGroup = withTenant(fn () => TaxGroup::query()->where('is_default', true)->firstOrFail());

    $this->put(route('fiscal.tax-groups.update', $taxGroup), [
        'name' => 'Grupo atualizado',
        'description' => 'Nova descrição',
        'active' => true,
        'icms' => ['cst' => '00', 'origin' => '0', 'rate_percent' => 12],
    ])->assertRedirect(route('fiscal.tax-groups.index'))->assertSessionHasNoErrors();

    withTenant(function () use ($taxGroup) {
        $fresh = $taxGroup->fresh(['icmsRules']);
        expect($fresh->name)->toBe('Grupo atualizado');
        expect($fresh->description)->toBe('Nova descrição');
        expect((float) $fresh->icmsRules->firstWhere('rule_scope', 'default')?->rate_percent)->toBe(12.0);
    });
});

test('listagem de grupos tributários carrega o formulário completo de criação', function () {
    actingAsTenantUser();

    $this->get(route('fiscal.tax-groups.index'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Fiscal/TaxGroups/Index')
            ->has('createFormProps.taxSituationCodes.icms')
            ->has('createFormProps.brazilianStates')
            ->has('createFormProps.rules'));
});

test('usuário autenticado pode editar regras do grupo tributário', function () {
    actingAsTenantUser();

    $taxGroup = withTenant(fn () => TaxGroup::query()->where('is_default', true)->firstOrFail());

    $response = $this->get(route('fiscal.tax-groups.edit', $taxGroup));

    $response->assertOk();
    $response->assertInertia(fn ($page) => $page
        ->component('Fiscal/TaxGroups/Edit')
        ->has('taxSituationCodes.icms')
        ->has('taxSituationCodes.ipi')
        ->has('taxSituationCodes.pis')
        ->has('taxSituationCodes.cofins')
        ->has('taxSituationCodes.ibs_cbs')
        ->has('taxSituationCodes.origin')
        ->has('taxSituationCodes.calculation_type')
        ->has('taxGroups')
        ->has('operationNatures')
        ->has('products')
        ->has('brazilianStates'));

    $update = $this->put(route('fiscal.tax-groups.update-rules', $taxGroup), [
        'icms' => ['cst' => '00', 'origin' => '0', 'rate_percent' => 12],
        'ipi' => ['cst' => '53', 'calculation_type' => 'percentual', 'rate_percent' => 0],
    ]);

    $update->assertRedirect(route('fiscal.tax-groups.index'));
});

test('edição de tributação carrega regras no overlay da listagem', function () {
    actingAsTenantUser();

    $taxGroup = withTenant(fn () => TaxGroup::query()->where('is_default', true)->firstOrFail());

    $this->get(route('fiscal.tax-groups.index', [
        '_modal' => 'edit',
        '_record' => $taxGroup->id,
    ]))->assertOk()->assertInertia(fn ($page) => $page
        ->component('Fiscal/TaxGroups/Index')
        ->where('modalProps.taxGroup.id', $taxGroup->id)
        ->has('modalProps.rules')
        ->has('modalProps.taxSituationCodes.icms'));
});

test('rejeita CST fora da tabela oficial', function () {
    actingAsTenantUser();

    $taxGroup = withTenant(fn () => TaxGroup::query()->where('is_default', true)->firstOrFail());

    $this->put(route('fiscal.tax-groups.update-rules', $taxGroup), [
        'icms' => ['cst' => 'XX'],
        'ipi' => ['cst' => '77', 'calculation_type' => 'foo'],
    ])->assertSessionHasErrors(['icms.cst', 'ipi.cst', 'ipi.calculation_type']);
});

test('simulador fiscal retorna cálculo', function () {
    actingAsTenantUser();

    $taxGroup = withTenant(fn () => TaxGroup::query()->where('is_default', true)->firstOrFail());

    $response = $this->postJson(route('fiscal.simulator.run'), [
        'base_amount' => 1000,
        'tax_group_id' => $taxGroup->id,
        'destination_state' => 'SP',
    ]);

    $response->assertOk();
    $response->assertJsonStructure(['legacy', 'reform', 'base_amount']);
});

test('simulador fiscal respeita o valor base digitado ao usar um cenário pronto', function () {
    actingAsTenantUser();

    $simulate = fn (float $baseAmount) => $this->postJson(route('fiscal.simulator.run'), [
        'base_amount' => $baseAmount,
        'scenario' => 'uniao',
        'lines' => [['type' => 'rental_movable', 'amount' => 1000]],
    ])->assertOk()->json();

    $thousand = $simulate(1000);
    $tenThousand = $simulate(10000);

    expect((float) $tenThousand['base_amount'])->toBe(10000.0)
        ->and((float) $tenThousand['legacy']['total'])->toBe(round((float) $thousand['legacy']['total'] * 10, 2));
});

test('simulador fiscal abre em tela de ferramenta', function () {
    actingAsTenantUser();

    $defaultId = withTenant(fn () => TaxGroup::query()->where('is_default', true)->value('id'));

    $this->get(route('fiscal.simulator.index'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Fiscal/Simulator/Index')
            ->has('taxGroups')
            ->has('operationNatures')
            ->has('products')
            ->has('brazilianStates')
            ->has('branches')
            ->where('defaultTaxGroupId', $defaultId));
});

test('usuário autenticado pode gerenciar situações configuráveis', function () {
    actingAsTenantUser();

    $response = $this->get(route('settings.statuses.index', ['entity_type' => 'partner']));
    $response->assertOk();
    $response->assertInertia(fn ($page) => $page->component('Settings/Statuses/Index'));

    $store = $this->post(route('settings.statuses.store'), [
        'entity_type' => 'partner',
        'key' => 'prospect',
        'label' => 'Prospect',
        'color' => 'blue',
        'is_active' => true,
    ]);

    $store->assertRedirect();
});

test('seed cria grupo tributário padrão', function () {
    actingAsTenantUser();

    withTenant(fn () => expect(TaxGroup::query()->where('is_default', true)->exists())->toBeTrue());
});
