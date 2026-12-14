<?php

use App\Enums\EntityType;
use App\Enums\StatusCategory;
use App\Models\CommercialDocument;
use App\Models\DocumentStatusInterval;
use App\Models\StatusDefinition;
use App\Models\StatusTransition;
use App\Services\Status\StatusRecordBackfiller;
use App\Services\Status\StatusWorkflowProvisioner;
use App\Support\Status\StatusBehaviorResolver;
use App\Support\Status\StatusCatalogRepository;
use App\Support\Status\StatusModuleRegistry;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

beforeEach(function () {
    $this->seed(DatabaseSeeder::class);
    actingAsTenantUser();
});

function makeSale(array $attributes = []): CommercialDocument
{
    return CommercialDocument::query()->create(array_merge([
        'type' => 'sale',
        'status' => 'draft',
        'number' => 'VEN-ST-'.uniqid(),
        'subtotal' => 10,
        'total' => 10,
    ], $attributes));
}

function customSaleSituation(string $key, string $base, array $attributes = []): StatusDefinition
{
    return StatusDefinition::query()->create(array_merge([
        'entity_type' => EntityType::Sale->value,
        'key' => $key,
        'base_status' => $base,
        'category' => app(StatusModuleRegistry::class)->for(EntityType::Sale)->baseState($base)->category->value,
        'label' => ucfirst(str_replace('_', ' ', $key)),
        'color' => '#F59E0B',
        'is_active' => true,
        'sort_order' => 50,
        'behaviors' => [],
    ], $attributes));
}

test('provisionamento liga cada situação do sistema ao estado base e é idempotente', function () {
    $definitions = StatusDefinition::query()->where('entity_type', EntityType::Sale->value)->get();

    expect($definitions->every(fn (StatusDefinition $definition) => $definition->base_status === $definition->key && $definition->is_system))->toBeTrue()
        ->and($definitions->where('is_initial', true))->toHaveCount(1)
        ->and($definitions->firstWhere('is_initial', true)->key)->toBe('draft');

    $transitions = StatusTransition::query()->count();
    $report = app(StatusWorkflowProvisioner::class)->provision();

    expect(StatusTransition::query()->count())->toBe($transitions)
        ->and(collect($report)->sum('created'))->toBe(0);
});

test('registro novo recebe a situação padrão do estado base e abre o histórico', function () {
    $sale = makeSale();

    $definition = StatusDefinition::query()->find($sale->status_definition_id);

    expect($definition)->not->toBeNull()
        ->and($definition->baseKey())->toBe('draft')
        ->and($sale->situationLabel())->toBe($definition->label)
        ->and($sale->statusCategory())->toBe(StatusCategory::Todo);

    expect(DocumentStatusInterval::query()->where('commercial_document_id', $sale->id)->whereNull('exited_at')->value('status_definition_id'))
        ->toBe($definition->id);
});

test('código legado que grava só o estado base troca a situação para a padrão da nova base', function () {
    $custom = customSaleSituation('aguardando_credito', 'draft');
    $sale = makeSale(['status_definition_id' => $custom->id]);

    expect($sale->fresh()->status_definition_id)->toBe($custom->id);

    $sale->update(['status' => 'pending']);

    $fresh = $sale->fresh();
    expect($fresh->status)->toBe('pending')
        ->and(StatusDefinition::query()->find($fresh->status_definition_id)->key)->toBe('pending');

    $intervals = DocumentStatusInterval::query()->where('commercial_document_id', $sale->id)->get();
    expect($intervals)->toHaveCount(2)
        ->and($intervals->whereNull('exited_at')->sole()->status)->toBe('pending')
        ->and($intervals->whereNotNull('exited_at')->sole()->status_definition_id)->toBe($custom->id);
});

test('gravar a chave de uma situação própria em status converte para base + situação', function () {
    $custom = customSaleSituation('em_separacao', 'approved');

    $sale = makeSale(['status' => 'em_separacao']);

    expect($sale->fresh()->status)->toBe('approved')
        ->and($sale->fresh()->status_definition_id)->toBe($custom->id);
});

test('escolher só a situação leva junto o estado base dela', function () {
    $custom = customSaleSituation('pronto_para_faturar', 'approved');
    $sale = makeSale();

    $sale->update(['status_definition_id' => $custom->id]);

    expect($sale->fresh()->status)->toBe('approved');
});

test('situação herda as capacidades da base e soma o bloqueio configurado', function () {
    $resolver = app(StatusBehaviorResolver::class);
    $locked = customSaleSituation('em_auditoria', 'draft', ['behaviors' => ['blocks_editing' => true]]);
    $sale = makeSale(['status_definition_id' => $locked->id]);

    expect($resolver->affectsStock(EntityType::Sale, 'approved'))->toBeTrue()
        ->and($resolver->affectsFinancial(EntityType::Sale, 'approved'))->toBeTrue()
        ->and($resolver->affectsStock(EntityType::Sale, 'draft'))->toBeFalse()
        ->and($resolver->blocksEditing(EntityType::Sale, 'cancelled'))->toBeTrue()
        ->and($resolver->blocksEditing(EntityType::Sale, 'draft'))->toBeFalse()
        ->and($resolver->blocksEditing(EntityType::Sale, 'em_auditoria'))->toBeTrue()
        ->and($sale->fresh()->statusBlocksEditing())->toBeTrue()
        ->and($resolver->showInListing(EntityType::FinancialTitle, 'cancelled'))->toBeFalse();
});

test('filtro por categoria usa o módulo de cada tipo de documento', function () {
    $draft = makeSale();
    $cancelled = makeSale(['status' => 'cancelled']);

    $todo = CommercialDocument::query()->whereStatusCategory(StatusCategory::Todo)->pluck('id');
    $cancelledIds = CommercialDocument::query()->whereStatusCategory(StatusCategory::Cancelled)->pluck('id');

    expect($todo)->toContain($draft->id)->not->toContain($cancelled->id)
        ->and($cancelledIds)->toContain($cancelled->id);
});

test('situação antiga do tenant sem base é ligada a uma base provisória e marcada para revisão', function () {
    DB::table('status_definitions')->insert([
        'id' => (string) Str::uuid(),
        'entity_type' => EntityType::Sale->value,
        'key' => 'faturado_legado',
        'label' => 'Faturado (legado)',
        'color' => 'green',
        'is_default' => false,
        'is_active' => true,
        'affects_stock' => true,
        'affects_financial' => true,
        'blocks_editing' => true,
        'show_in_listing' => true,
        'sort_order' => 3,
        'created_at' => now(),
        'updated_at' => now(),
    ]);
    $saleId = (string) Str::uuid();
    DB::table('commercial_documents')->insert([
        'id' => $saleId,
        'uuid' => (string) Str::uuid(),
        'type' => 'sale',
        'status' => 'faturado_legado',
        'number' => 'VEN-LEGADO-1',
        'subtotal' => 10,
        'total' => 10,
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $report = app(StatusWorkflowProvisioner::class)->provision(EntityType::Sale->value);
    $legacy = StatusDefinition::query()->where('entity_type', 'sale')->where('key', 'faturado_legado')->first();

    expect($report['sale']['needs_review'])->toBe(['faturado_legado'])
        ->and($legacy->base_status)->toBe('approved')
        ->and($legacy->needs_review)->toBeTrue()
        ->and($legacy->behaviors)->toBe(['blocks_editing' => true]);

    $backfill = app(StatusRecordBackfiller::class)->backfill(EntityType::Sale->value);
    $row = DB::table('commercial_documents')->find($saleId);

    expect($backfill['sale']['converted'])->toBe(1)
        ->and($row->status)->toBe('approved')
        ->and($row->status_definition_id)->toBe($legacy->id);

    $again = app(StatusRecordBackfiller::class)->backfill(EntityType::Sale->value);
    expect($again['sale']['converted'])->toBe(0)
        ->and($again['sale']['linked'])->toBe(0)
        ->and($again['sale']['unknown'])->toBe([]);
});

test('catálogo em cache é invalidado quando uma situação muda', function () {
    $catalog = app(StatusCatalogRepository::class);
    $draft = $catalog->find(EntityType::Sale, 'draft');

    $draft->update(['label' => 'Digitando']);

    expect(app(StatusCatalogRepository::class)->find(EntityType::Sale, 'draft')->label)->toBe('Digitando');
});
