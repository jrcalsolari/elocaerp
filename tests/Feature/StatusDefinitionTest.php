<?php

use App\Enums\EntityType;
use App\Models\StatusDefinition;
use Database\Seeders\DatabaseSeeder;

require_once __DIR__.'/../Helpers/TenantHelpers.php';

beforeEach(function () {
    $this->seed(DatabaseSeeder::class);
});

test('usuário autenticado pode listar situações no padrão de listagem', function () {
    actingAsTenantUser();

    $this->get(route('settings.statuses.index'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Settings/Statuses/Index')
            ->has('statuses.data')
            ->has('tqlSchema')
            ->has('fieldLabels')
            ->has('entityTypes')
            ->has('moduleCounts')
            ->missing('entityType')
        );
});

test('busca de situações encontra rótulo e nome do módulo', function () {
    actingAsTenantUser();

    $this->get(route('settings.statuses.index', ['search' => 'Em aberto']))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Settings/Statuses/Index')
            ->where('filters.search', 'Em aberto')
            ->has('statuses.data')
            ->where('statuses.data.0.label', 'Em aberto')
        );

    $this->get(route('settings.statuses.index', ['search' => 'Locação']))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('filters.search', 'Locação')
            ->where('statuses.total', fn ($total) => $total > 0)
            ->where('statuses.data', fn ($rows) => collect($rows)->isNotEmpty()
                && collect($rows)->every(
                    fn ($row) => ($row['entity_type'] ?? null) === EntityType::Rental->value
                ))
        );
});

test('filtro por módulo restringe a listagem de situações', function () {
    actingAsTenantUser();

    $this->get(route('settings.statuses.index', ['entity_type' => EntityType::Partner->value]))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('filters.entity_type', EntityType::Partner->value)
            ->where('statuses.data', fn ($rows) => collect($rows)->every(
                fn ($row) => ($row['entity_type'] ?? null) === EntityType::Partner->value
            ))
            ->where('moduleCounts.partner', fn ($count) => $count >= 2)
        );
});

test('modal de edição devolve a situação pedida', function () {
    actingAsTenantUser();

    $status = withTenant(fn () => StatusDefinition::query()
        ->where('entity_type', EntityType::Rental)
        ->where('key', 'draft')
        ->first());

    $this->get(route('settings.statuses.index', [
        '_modal' => 'edit',
        '_record' => $status->id,
    ]))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('modalProps.record.id', $status->id)
            ->where('modalProps.record.label', 'Em aberto')
            ->has('modalProps.entityTypes')
        );
});

test('usuário autenticado pode cadastrar situação', function () {
    actingAsTenantUser();

    $this->post(route('settings.statuses.store'), [
        'entity_type' => EntityType::Partner->value,
        'base_status' => 'active',
        'key' => 'em_analise',
        'label' => 'Em análise',
        'color' => '#d97706',
        'is_active' => true,
        'behaviors' => ['blocks_editing' => false],
    ])->assertRedirect()->assertSessionHasNoErrors();

    withTenant(function () {
        $status = StatusDefinition::query()->where('key', 'em_analise')->first();
        expect($status)->not->toBeNull();
        expect($status->label)->toBe('Em análise');
        expect($status->entity_type)->toBe(EntityType::Partner);
        expect($status->base_status)->toBe('active');
        expect($status->is_system)->toBeFalse();
    });
});

test('cadastro sem chave gera a chave a partir do nome e exige o estado base', function () {
    actingAsTenantUser();

    $this->post(route('settings.statuses.store'), [
        'entity_type' => EntityType::Partner->value,
        'label' => 'Sem chave',
    ])->assertSessionHasErrors('base_status');

    $this->post(route('settings.statuses.store'), [
        'entity_type' => EntityType::Partner->value,
        'base_status' => 'inactive',
        'label' => 'Bloqueado por crédito',
    ])->assertRedirect()->assertSessionHasNoErrors();

    withTenant(fn () => expect(StatusDefinition::query()->where('label', 'Bloqueado por crédito')->value('key'))->toBe('bloqueado_por_credito'));
});

test('usuário autenticado pode atualizar situação', function () {
    actingAsTenantUser();

    $status = withTenant(fn () => StatusDefinition::query()->create([
        'entity_type' => EntityType::Product,
        'key' => 'rascunho',
        'base_status' => 'active',
        'label' => 'Rascunho',
        'color' => 'gray',
        'is_active' => true,
        'sort_order' => 1,
    ]));

    $this->put(route('settings.statuses.update', $status), [
        'label' => 'Rascunho interno',
        'color' => 'blue',
        'is_active' => true,
        'blocks_editing' => true,
    ])->assertRedirect()->assertSessionHasNoErrors();

    withTenant(function () use ($status) {
        expect($status->fresh()->label)->toBe('Rascunho interno');
        expect($status->fresh()->behaviors)->toBe(['blocks_editing' => true]);
        expect($status->fresh()->blocks_editing)->toBeTrue();
    });
});

test('seeder cria situações de locação e demais módulos', function () {
    actingAsTenantUser();

    withTenant(function () {
        $rental = StatusDefinition::query()
            ->where('entity_type', EntityType::Rental)
            ->orderBy('sort_order')
            ->get();

        expect($rental->pluck('key')->all())->toContain('draft', 'active', 'completed', 'cancelled');
        expect($rental->firstWhere('key', 'draft')?->label)->toBe('Em aberto');
        expect($rental->firstWhere('key', 'active')?->label)->toBe('Ativo');
        expect($rental->firstWhere('is_default', true)?->key)->toBe('draft');

        foreach ([
            EntityType::Quotation,
            EntityType::Sale,
            EntityType::Ticket,
            EntityType::FinancialTitle,
            EntityType::Shipment,
        ] as $type) {
            expect(StatusDefinition::query()->where('entity_type', $type)->count())->toBeGreaterThan(0);
        }
    });
});

test('catálogo de situações é compartilhado no inertia', function () {
    actingAsTenantUser();

    $this->get(route('commercial.rentals.index'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->has('statusCatalogs.rental.formOptions')
            ->where('statusCatalogs.rental.default', 'draft')
            ->where('statusCatalogs.rental.labels.draft', 'Em aberto')
            ->where('statusCatalogs.rental.labels.active', 'Ativo')
        );
});
