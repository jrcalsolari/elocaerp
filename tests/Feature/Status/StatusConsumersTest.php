<?php

use App\Enums\EntityType;
use App\Http\Middleware\HandleInertiaRequests;
use App\Models\CommercialDocument;
use App\Models\StatusDefinition;
use App\Services\Status\StatusRecordPanel;
use App\Services\Status\StatusWorkflowProvisioner;
use App\Support\Http\KanbanListBuilder;
use App\Support\Status\StatusDefinitionJoin;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Http\Request;

beforeEach(function () {
    $this->seed(DatabaseSeeder::class);
    $this->user = actingAsTenantUser();
});

function consumerSale(string $status = 'draft'): CommercialDocument
{
    return CommercialDocument::query()->create([
        'type' => 'sale',
        'status' => $status,
        'number' => 'SALE-CON-'.uniqid(),
        'subtotal' => 50,
        'total' => 50,
    ]);
}

function consumerSituation(string $key, string $base): StatusDefinition
{
    $definition = StatusDefinition::query()->create([
        'entity_type' => 'sale',
        'key' => $key,
        'base_status' => $base,
        'category' => 'todo',
        'label' => 'Aguardando crédito',
        'color' => '#8B5CF6',
        'is_active' => true,
        'sort_order' => 2,
    ]);

    app(StatusWorkflowProvisioner::class)->seedTransitionsForDefinition($definition);

    return $definition;
}

test('o nome da situação vem da situação do registro, não da base gravada em status', function () {
    withTenant(function () {
        $custom = consumerSituation('aguardando_credito', 'draft');
        $sale = consumerSale();
        $sale->forceFill(['status_definition_id' => $custom->id])->save();

        $label = StatusDefinitionJoin::addLabelSelect(CommercialDocument::query()->whereKey($sale->id), EntityType::Sale)->value('status_label');
        $counts = StatusDefinitionJoin::countByLabel(CommercialDocument::query()->whereKey($sale->id));

        expect($sale->fresh()->status)->toBe('draft')
            ->and($label)->toBe('Aguardando crédito')
            ->and($counts->all())->toBe(['Aguardando crédito' => 1]);
    });
});

test('o kanban agrupa por situação: a situação própria tem coluna com seus registros', function () {
    withTenant(function () {
        $custom = consumerSituation('aguardando_credito', 'draft');
        $inCustom = consumerSale();
        $inCustom->forceFill(['status_definition_id' => $custom->id])->save();
        $inDraft = consumerSale();

        $board = KanbanListBuilder::make(
            CommercialDocument::query()->where('type', 'sale')->whereIn('id', [$inCustom->id, $inDraft->id]),
            new Request,
            KanbanListBuilder::statusesFor(EntityType::Sale),
        );
        $columns = collect($board['columns'])->keyBy('key');

        expect($columns['aguardando_credito']['items']->pluck('id')->all())->toBe([$inCustom->id])
            ->and($columns['aguardando_credito']['situation_id'])->toBe($custom->id)
            ->and($columns['aguardando_credito']['entity_type'])->toBe('sale')
            ->and($columns['draft']['items']->pluck('id')->all())->toBe([$inDraft->id]);
    });
});

test('o painel de situação traz a atual, as ações e o histórico com quem mudou', function () {
    $sale = withTenant(fn () => consumerSale());

    $this->post(route('status-transitions.store'), [
        'entity_type' => 'sale',
        'record_id' => $sale->id,
        'to' => 'pending',
        'comment' => 'Enviado para aprovação',
    ])->assertSessionHasNoErrors();

    $panel = withTenant(fn () => app(StatusRecordPanel::class)->build('sale', $sale->id, $this->user));

    expect($panel['current']['base'])->toBe('pending')
        ->and($panel['can_transition'])->toBeTrue()
        ->and(collect($panel['options'])->pluck('to.base')->all())->toContain('approved')
        ->and($panel['history'][0]['is_current'])->toBeTrue()
        ->and($panel['history'][0]['comment'])->toBe('Enviado para aprovação')
        ->and($panel['history'][0]['user'])->toBe($this->user->name)
        ->and(collect($panel['history'])->pluck('situation.base')->all())->toContain('draft');
});

test('a prop statusPanel só é calculada quando a tela pede o registro', function () {
    $sale = withTenant(fn () => consumerSale());

    $this->get(route('operation.sales.index'))
        ->assertInertia(fn ($page) => $page->missing('statusPanel'));

    $this->withHeaders([
        'X-Inertia' => 'true',
        'X-Inertia-Version' => (string) app(HandleInertiaRequests::class)->version(request()),
        'X-Inertia-Partial-Component' => 'Operation/Sales/Index',
        'X-Inertia-Partial-Data' => 'statusPanel',
    ])->post(route('inertia.workspace'), [
        '_target_route' => 'operation.sales.index',
        '_status_entity' => 'sale',
        '_status_record' => $sale->id,
    ])
        ->assertOk()
        ->assertJsonPath('props.statusPanel.record_id', $sale->id)
        ->assertJsonPath('props.statusPanel.current.base', 'draft');
});
