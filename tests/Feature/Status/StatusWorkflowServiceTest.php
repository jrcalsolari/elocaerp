<?php

use App\Enums\EntityType;
use App\Models\CommercialDocument;
use App\Models\DocumentStatusInterval;
use App\Models\StatusDefinition;
use App\Models\StatusTransition;
use App\Models\User;
use App\Services\Status\StatusWorkflowProvisioner;
use App\Services\Status\StatusWorkflowService;
use App\Support\Status\StatusCatalogRepository;
use App\Support\Status\StatusModuleRegistry;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Validation\ValidationException;

beforeEach(function () {
    $this->seed(DatabaseSeeder::class);
    $this->user = actingAsTenantUser();
});

function makeDocument(string $type, string $status, array $attributes = []): CommercialDocument
{
    return CommercialDocument::query()->create(array_merge([
        'type' => $type,
        'status' => $status,
        'number' => strtoupper($type).'-WF-'.uniqid(),
        'subtotal' => 100,
        'total' => 100,
    ], $attributes));
}

function situation(EntityType $entityType, string $key): StatusDefinition
{
    return StatusDefinition::query()->where('entity_type', $entityType->value)->where('key', $key)->firstOrFail();
}

function customSituation(EntityType $entityType, string $key, string $base, array $behaviors = []): StatusDefinition
{
    $definition = StatusDefinition::query()->create([
        'entity_type' => $entityType->value,
        'key' => $key,
        'base_status' => $base,
        'category' => app(StatusModuleRegistry::class)->for($entityType)->baseState($base)->category->value,
        'label' => ucfirst(str_replace('_', ' ', $key)),
        'color' => '#8B5CF6',
        'is_active' => true,
        'sort_order' => 40,
        'behaviors' => $behaviors,
    ]);

    app(StatusWorkflowProvisioner::class)->seedTransitionsForDefinition($definition);

    return $definition;
}

test('ações disponíveis seguem o fluxo e escondem estados que só o sistema define', function () {
    $rental = makeDocument('rental', 'approved');

    $targets = collect(app(StatusWorkflowService::class)->availableTransitions($rental))->pluck('to.key');

    expect($targets->all())->toEqualCanonicalizing(['draft', 'pending_signature'])
        ->and($targets)->not->toContain('active')
        ->and($targets)->not->toContain('cancelled');
});

test('transição para situação própria na mesma base troca só a situação e registra comentário', function () {
    $quotation = makeDocument('quotation', 'draft');
    $waiting = customSituation(EntityType::Quotation, 'aguardando_cliente', 'draft');

    $updated = app(StatusWorkflowService::class)->transition($quotation, $waiting, ['comment' => 'Cliente pediu prazo']);

    expect($updated->status)->toBe('draft')
        ->and($updated->status_definition_id)->toBe($waiting->id);

    $open = DocumentStatusInterval::query()->where('commercial_document_id', $quotation->id)->whereNull('exited_at')->first();
    expect($open->status_definition_id)->toBe($waiting->id)
        ->and($open->comment)->toBe('Cliente pediu prazo')
        ->and($open->status_transition_id)->not->toBeNull();
});

test('transição entre bases usa o handler do módulo e cai direto na situação escolhida', function () {
    $rental = makeDocument('rental', 'draft');
    $ready = customSituation(EntityType::Rental, 'pronta_para_envio', 'approved');

    $updated = app(StatusWorkflowService::class)->transition($rental, $ready);

    expect($updated->status)->toBe('approved')
        ->and($updated->status_definition_id)->toBe($ready->id)
        ->and(DocumentStatusInterval::query()->where('commercial_document_id', $rental->id)->count())->toBe(2);
});

test('motor recusa ir para estado não permitido pelo sistema', function () {
    $rental = makeDocument('rental', 'draft');

    app(StatusWorkflowService::class)->transition($rental, situation(EntityType::Rental, 'completed'));
})->throws(ValidationException::class);

test('transição desligada no fluxo deixa de ser oferecida e é recusada', function () {
    $quotation = makeDocument('quotation', 'draft');
    $draft = situation(EntityType::Quotation, 'draft');
    $pending = situation(EntityType::Quotation, 'pending');

    StatusTransition::query()
        ->where('from_status_definition_id', $draft->id)
        ->where('to_status_definition_id', $pending->id)
        ->update(['is_active' => false]);
    app(StatusCatalogRepository::class)->flush();

    $targets = collect(app(StatusWorkflowService::class)->availableTransitions($quotation))->pluck('to.key');
    expect($targets)->not->toContain('pending');

    expect(fn () => app(StatusWorkflowService::class)->transition($quotation, $pending))->toThrow(ValidationException::class);
});

test('transição com permissão, comentário obrigatório e condição TQL', function () {
    $quotation = makeDocument('quotation', 'draft', ['total' => 50]);
    $draft = situation(EntityType::Quotation, 'draft');
    $approved = situation(EntityType::Quotation, 'approved');

    $edge = StatusTransition::query()
        ->where('from_status_definition_id', $draft->id)
        ->where('to_status_definition_id', $approved->id)
        ->firstOrFail();
    $edge->update(['requires_comment' => true, 'condition_tql' => 'total > 100']);

    $service = app(StatusWorkflowService::class);

    expect(collect($service->availableTransitions($quotation))->pluck('to.key'))->not->toContain('approved');

    $quotation->update(['total' => 500]);
    $option = collect($service->availableTransitions($quotation->fresh()))->firstWhere('to.key', 'approved');
    expect($option['requires_comment'])->toBeTrue();

    expect(fn () => $service->transition($quotation->fresh(), $approved))->toThrow(ValidationException::class);

    $edge->update(['required_permission' => 'permissao.inexistente']);
    $operator = User::factory()->create();
    expect(fn () => $service->transition($quotation->fresh(), $approved, ['comment' => 'ok'], $operator))
        ->toThrow(ValidationException::class);

    $edge->update(['required_permission' => null]);
    $updated = $service->transition($quotation->fresh(), $approved, ['comment' => 'Cliente aprovou']);
    expect($updated->status)->toBe('approved');
});

test('campos obrigatórios da transição podem ser preenchidos no próprio pedido', function () {
    $quotation = makeDocument('quotation', 'draft', ['notes' => null]);
    $pending = situation(EntityType::Quotation, 'pending');

    StatusTransition::query()
        ->where('from_status_definition_id', situation(EntityType::Quotation, 'draft')->id)
        ->where('to_status_definition_id', $pending->id)
        ->update(['required_fields' => json_encode(['notes'])]);
    app(StatusCatalogRepository::class)->flush();

    $service = app(StatusWorkflowService::class);

    expect(fn () => $service->transition($quotation, $pending))->toThrow(ValidationException::class);

    $updated = $service->transition($quotation->fresh(), $pending, ['fields' => ['notes' => 'Enviado por e-mail']]);
    expect($updated->status)->toBe('pending')
        ->and($updated->notes)->toBe('Enviado por e-mail');
});

test('repetir a mesma transição não muda nada (idempotente)', function () {
    $quotation = makeDocument('quotation', 'draft');
    $pending = situation(EntityType::Quotation, 'pending');
    $service = app(StatusWorkflowService::class);

    $service->transition($quotation, $pending);
    $service->transition($quotation->fresh(), $pending);

    expect(DocumentStatusInterval::query()->where('commercial_document_id', $quotation->id)->count())->toBe(2);
});
