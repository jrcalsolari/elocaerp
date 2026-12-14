<?php

use App\Enums\EntityType;
use App\Models\CommercialDocument;
use App\Models\StatusDefinition;
use App\Models\StatusTransition;
use Database\Seeders\DatabaseSeeder;

beforeEach(function () {
    $this->seed(DatabaseSeeder::class);
    actingAsTenantUser();
});

function settingsSituation(string $key, EntityType $entityType = EntityType::Sale): StatusDefinition
{
    return withTenant(fn () => StatusDefinition::query()->where('entity_type', $entityType->value)->where('key', $key)->firstOrFail());
}

function createSaleSituation(string $label, string $base, array $extra = []): StatusDefinition
{
    test()->post(route('settings.statuses.store'), [
        'entity_type' => EntityType::Sale->value,
        'base_status' => $base,
        'label' => $label,
        ...$extra,
    ])->assertSessionHasNoErrors();

    return withTenant(fn () => StatusDefinition::query()->where('entity_type', EntityType::Sale->value)->where('label', $label)->firstOrFail());
}

test('a listagem envia o schema dos módulos com bases e comportamentos próprios', function () {
    $this->get(route('settings.statuses.index', ['entity_type' => EntityType::Sale->value]))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->has('statusModules')
            ->where('statusModules', fn ($modules) => collect($modules)->firstWhere('entity_type', 'sale') !== null
                && collect(collect($modules)->firstWhere('entity_type', 'sale')['bases'])->pluck('key')->contains('approved'))
            ->where('statuses.data.0.category', fn ($category) => in_array($category, ['todo', 'in_progress', 'done', 'cancelled'], true))
            ->has('statuses.data.0.records_count')
            ->where('entityTypes', fn ($types) => collect($types)->pluck('value')->doesntContain('contract'))
        );
});

test('a situação herda a categoria da base e ignora comportamentos travados pela base', function () {
    $situation = createSaleSituation('Cancelada por crédito', 'cancelled', [
        'color' => '#dc2626',
        'behaviors' => ['blocks_editing' => false, 'requires_comment' => true, 'inexistente' => true],
    ]);

    expect($situation->category->value)->toBe('cancelled')
        ->and($situation->behaviors)->toBe(['requires_comment' => true])
        ->and($situation->blocks_editing)->toBeTrue();

    withTenant(fn () => expect(StatusTransition::query()->where('to_status_definition_id', $situation->id)->exists())->toBeTrue());
});

test('comportamento numérico é validado pelas regras do módulo', function () {
    $this->post(route('settings.statuses.store'), [
        'entity_type' => EntityType::Sale->value,
        'base_status' => 'draft',
        'label' => 'Com SLA inválido',
        'behaviors' => ['sla_hours' => 0],
    ])->assertSessionHasErrors('behaviors.sla_hours');

    $this->post(route('settings.statuses.store'), [
        'entity_type' => EntityType::Sale->value,
        'base_status' => 'draft',
        'label' => 'Cor inválida',
        'color' => 'verde-limão',
    ])->assertSessionHasErrors('color');
});

test('módulo sem situações próprias recusa criação', function () {
    $this->post(route('settings.statuses.store'), [
        'entity_type' => EntityType::BillingCycle->value,
        'base_status' => 'pending',
        'label' => 'Minha situação',
    ])->assertSessionHasErrors('entity_type');
});

test('definir como inicial troca a inicial do módulo de forma atômica', function () {
    $situation = createSaleSituation('Aguardando crédito', 'draft');

    $this->post(route('settings.statuses.initial', $situation))->assertSessionHasNoErrors();

    withTenant(function () use ($situation) {
        $initials = StatusDefinition::query()->where('entity_type', 'sale')->where('is_initial', true)->pluck('id')->all();

        expect($initials)->toBe([$situation->id]);
    });

    $this->post(route('settings.statuses.initial', settingsSituation('cancelled')))->assertSessionHasErrors('is_initial');
});

test('situação do sistema não pode ser excluída', function () {
    $this->delete(route('settings.statuses.destroy', settingsSituation('pending')))
        ->assertRedirect();

    withTenant(fn () => expect(StatusDefinition::query()->where('entity_type', 'sale')->where('key', 'pending')->exists())->toBeTrue());
});

test('excluir situação em uso exige destino e move os registros', function () {
    $situation = createSaleSituation('Aguardando crédito', 'draft');

    $document = withTenant(fn () => CommercialDocument::query()->create([
        'type' => 'sale',
        'status' => 'draft',
        'status_definition_id' => $situation->id,
        'number' => 'SALE-SET-'.uniqid(),
        'subtotal' => 10,
        'total' => 10,
    ]));

    $this->delete(route('settings.statuses.destroy', $situation))->assertRedirect();
    withTenant(fn () => expect(StatusDefinition::query()->find($situation->id))->not->toBeNull());

    $this->delete(route('settings.statuses.destroy', $situation), ['migrate_to' => settingsSituation('cancelled')->id])
        ->assertSessionHasErrors('migrate_to');

    $draft = settingsSituation('draft');
    $this->delete(route('settings.statuses.destroy', $situation), ['migrate_to' => $draft->id])
        ->assertSessionHasNoErrors();

    withTenant(function () use ($situation, $document, $draft) {
        expect(StatusDefinition::query()->find($situation->id))->toBeNull()
            ->and($document->fresh()->status_definition_id)->toBe($draft->id)
            ->and($document->fresh()->status)->toBe('draft');
    });
});

test('o fluxo recusa transição que o motor não suporta e desativa as removidas', function () {
    $draft = settingsSituation('draft');
    $pending = settingsSituation('pending');
    $completed = settingsSituation('completed');

    $this->put(route('settings.statuses.workflow.update'), [
        'entity_type' => 'sale',
        'transitions' => [['from_id' => $draft->id, 'to_id' => $completed->id]],
    ])->assertSessionHasErrors('transitions.0');

    $this->put(route('settings.statuses.workflow.update'), [
        'entity_type' => 'sale',
        'transitions' => [['from_id' => $draft->id, 'to_id' => $pending->id, 'label' => 'Enviar para aprovação', 'requires_comment' => true, 'condition_tql' => 'isso não é tql (']],
    ])->assertSessionHasErrors('transitions.0.condition_tql');

    $this->put(route('settings.statuses.workflow.update'), [
        'entity_type' => 'sale',
        'transitions' => [['from_id' => $draft->id, 'to_id' => $pending->id, 'label' => 'Enviar para aprovação', 'requires_comment' => true]],
    ])->assertSessionHasNoErrors();

    withTenant(function () use ($draft, $pending) {
        $active = StatusTransition::query()->where('entity_type', 'sale')->where('is_active', true)->get();

        expect($active)->toHaveCount(1)
            ->and($active->first()->from_status_definition_id)->toBe($draft->id)
            ->and($active->first()->to_status_definition_id)->toBe($pending->id)
            ->and($active->first()->label)->toBe('Enviar para aprovação')
            ->and($active->first()->requires_comment)->toBeTrue()
            ->and(StatusTransition::query()->where('entity_type', 'sale')->where('is_active', false)->exists())->toBeTrue();
    });
});

test('o fluxo de módulo definido pelo sistema não é editável', function () {
    $this->put(route('settings.statuses.workflow.update'), [
        'entity_type' => EntityType::FiscalDocument->value,
        'transitions' => [],
    ])->assertSessionHasErrors('entity_type');
});

test('reordenar grava a ordem pela posição', function () {
    $ids = withTenant(fn () => StatusDefinition::query()->where('entity_type', 'sale')->orderByDesc('sort_order')->pluck('id')->all());

    $this->post(route('settings.statuses.reorder'), ['entity_type' => 'sale', 'ids' => $ids])->assertSessionHasNoErrors();

    withTenant(fn () => expect(StatusDefinition::query()->where('entity_type', 'sale')->orderBy('sort_order')->pluck('id')->all())->toBe($ids));
});

test('o modal de edição traz uso e situações irmãs', function () {
    $situation = settingsSituation('draft');

    $this->get(route('settings.statuses.index', ['_modal' => 'edit', '_record' => $situation->id]))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('modalProps.record.base_status', 'draft')
            ->has('modalProps.usage.records')
            ->has('modalProps.siblings')
        );
});
