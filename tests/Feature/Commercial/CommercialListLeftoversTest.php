<?php

use App\Enums\CommercialDocumentStatus;
use App\Enums\CommercialDocumentType;
use App\Enums\EntityType;
use App\Models\CommercialDocument;
use App\Models\Partner;
use App\Models\Product;
use App\Services\Commercial\CommercialListDashboard;
use App\Support\Status\StatusDefinitionJoin;
use Database\Seeders\DatabaseSeeder;

require_once __DIR__.'/../../Helpers/TenantHelpers.php';

beforeEach(function () {
    $this->seed(DatabaseSeeder::class);
});

test('listagens comerciais devolvem chips de status', function () {
    actingAsTenantUser();

    $this->get(route('commercial.quotations.index'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Commercial/Quotations/Index')
            ->has('summary.draft')
            ->has('summary.pending')
            ->has('summary.approved')
            ->has('summary.completed')
            ->has('summary.cancelled')
            ->has('summary.total')
            ->missing('summary.open')
        );

    $this->get(route('commercial.rentals.index'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Commercial/Rentals/Index')
            ->has('summary.draft')
            ->has('summary.active')
            ->has('summary.completed')
            ->has('summary.cancelled')
            ->missing('summary.open')
        );

    $this->get(route('operation.sales.index'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Operation/Sales/Index')
            ->has('summary.draft')
            ->has('summary.pending')
            ->has('summary.completed')
            ->has('summary.cancelled')
            ->missing('summary.open')
        );
});

test('chip de status filtra orçamentos da listagem', function () {
    actingAsTenantUser();

    [$draftNumber, $doneNumber] = withTenant(function () {
        $draft = CommercialDocument::query()->create([
            'type' => CommercialDocumentType::Quotation,
            'status' => CommercialDocumentStatus::Draft,
            'number' => 'ORC-CHIP-DRAFT-'.uniqid(),
            'total' => 80,
        ]);
        $done = CommercialDocument::query()->create([
            'type' => CommercialDocumentType::Quotation,
            'status' => CommercialDocumentStatus::Completed,
            'number' => 'ORC-CHIP-DONE-'.uniqid(),
            'total' => 120,
        ]);

        return [$draft->number, $done->number];
    });

    $response = $this->get(route('commercial.quotations.index', ['summary_card' => 'draft']));

    $response->assertOk()->assertInertia(fn ($page) => $page
        ->where('filters.summary_card', 'draft')
        ->has('summary.draft')
    );

    $rows = collect($response->original->getData()['page']['props']['items']['data']);

    expect($rows->pluck('number'))->toContain($draftNumber)
        ->and($rows->pluck('number'))->not->toContain($doneNumber);
});

test('overlay duplicar orçamento pré-preenche sem id', function () {
    actingAsTenantUser();

    $doc = withTenant(function () {
        $customer = Partner::query()->where('is_client', true)->firstOrFail();
        $product = Product::query()->where('is_service', false)->firstOrFail();

        $quotation = CommercialDocument::query()->create([
            'type' => CommercialDocumentType::Quotation,
            'status' => CommercialDocumentStatus::Draft,
            'number' => 'ORC-DUP-'.uniqid(),
            'notes' => 'Cópia de teste',
            'total' => 150,
        ]);
        $quotation->attachParty($customer->id, 'customer');
        $quotation->items()->create([
            'product_id' => $product->id,
            'quantity' => 2,
            'unit_price' => 75,
            'total' => 150,
        ]);

        return $quotation->fresh(['items', 'parties']);
    });

    $this->get(route('commercial.quotations.index', [
        '_modal' => 'duplicate',
        '_record' => $doc->id,
    ]))->assertOk()->assertInertia(fn ($page) => $page
        ->component('Commercial/Quotations/Index')
        ->where('modalProps.duplicateSourceId', $doc->id)
        ->missing('modalProps.record.id')
        ->where('modalProps.record.notes', 'Cópia de teste')
        ->has('modalProps.record.items', 1)
        ->has('modalProps.partners')
    );
});

test('overlay duplicar locação draft pré-preenche sem id', function () {
    actingAsTenantUser();

    $doc = withTenant(function () {
        $customer = Partner::query()->where('is_client', true)->firstOrFail();

        $rental = CommercialDocument::query()->create([
            'type' => CommercialDocumentType::Rental,
            'status' => CommercialDocumentStatus::Draft,
            'number' => 'LOC-DUP-'.uniqid(),
            'notes' => 'Locação para copiar',
            'total' => 200,
        ]);
        $rental->attachParty($customer->id, 'customer');

        return $rental;
    });

    $this->get(route('commercial.rentals.index', [
        '_modal' => 'duplicate',
        '_record' => $doc->id,
    ]))->assertOk()->assertInertia(fn ($page) => $page
        ->where('modalProps.duplicateSourceId', $doc->id)
        ->missing('modalProps.record.id')
        ->where('modalProps.record.notes', 'Locação para copiar')
    );
});

test('overlay duplicar locação ativa não devolve props', function () {
    actingAsTenantUser();

    $doc = withTenant(function () {
        return CommercialDocument::query()->create([
            'type' => CommercialDocumentType::Rental,
            'status' => CommercialDocumentStatus::Active,
            'number' => 'LOC-DUP-ACTIVE-'.uniqid(),
            'total' => 200,
        ]);
    });

    $this->get(route('commercial.rentals.index', [
        '_modal' => 'duplicate',
        '_record' => $doc->id,
    ]))->assertOk()->assertInertia(fn ($page) => $page
        ->missing('modalProps.duplicateSourceId')
        ->missing('modalProps.record')
    );
});

test('overlay duplicar venda draft pré-preenche sem id', function () {
    actingAsTenantUser();

    $doc = withTenant(function () {
        $customer = Partner::query()->where('is_client', true)->firstOrFail();
        $product = Product::query()->where('is_service', false)->firstOrFail();

        $sale = CommercialDocument::query()->create([
            'type' => CommercialDocumentType::Sale,
            'status' => CommercialDocumentStatus::Draft,
            'number' => 'VEN-DUP-'.uniqid(),
            'notes' => 'Venda para copiar',
            'total' => 90,
        ]);
        $sale->attachParty($customer->id, 'customer');
        $sale->items()->create([
            'product_id' => $product->id,
            'quantity' => 1,
            'unit_price' => 90,
            'total' => 90,
        ]);

        return $sale;
    });

    $this->get(route('operation.sales.index', [
        '_modal' => 'duplicate',
        '_record' => $doc->id,
    ]))->assertOk()->assertInertia(fn ($page) => $page
        ->component('Operation/Sales/Index')
        ->where('modalProps.duplicateSourceId', $doc->id)
        ->missing('modalProps.record.id')
        ->where('modalProps.record.notes', 'Venda para copiar')
        ->has('modalProps.record.items', 1)
    );
});

test('overlay duplicar venda concluída não devolve props', function () {
    actingAsTenantUser();

    $doc = withTenant(function () {
        return CommercialDocument::query()->create([
            'type' => CommercialDocumentType::Sale,
            'status' => CommercialDocumentStatus::Completed,
            'number' => 'VEN-DUP-DONE-'.uniqid(),
            'total' => 90,
        ]);
    });

    $this->get(route('operation.sales.index', [
        '_modal' => 'duplicate',
        '_record' => $doc->id,
    ]))->assertOk()->assertInertia(fn ($page) => $page
        ->missing('modalProps.duplicateSourceId')
        ->missing('modalProps.record')
    );
});

test('orçamento em aberto com validade vencida aparece no painel', function () {
    actingAsTenantUser();

    CommercialDocument::query()->create([
        'type' => CommercialDocumentType::Quotation,
        'number' => 'ORC-QA-LATE',
        'status' => 'draft',
        'issue_date' => now()->subMonth()->toDateString(),
        'valid_until' => now()->subDay()->toDateString(),
        'subtotal' => 10,
        'total' => 10,
    ]);

    $expired = CommercialDocument::query()
        ->where('type', CommercialDocumentType::Quotation)
        ->whereIn('status', ['draft', 'pending'])
        ->whereNotNull('valid_until')
        ->whereDate('valid_until', '<', now()->toDateString())
        ->count();

    $dashboard = app(CommercialListDashboard::class)->quotations();
    $insight = collect($dashboard['insights'])->firstWhere('title', 'Validade vencida');
    $expected = $expired === 1
        ? '1 orçamento em aberto ou pendente já passou da validade.'
        : $expired.' orçamentos em aberto ou pendentes já passaram da validade.';
    $expiredDrafts = CommercialDocument::query()
        ->where('type', CommercialDocumentType::Quotation)
        ->where('status', 'draft')
        ->whereNotNull('valid_until')
        ->whereDate('valid_until', '<', now()->toDateString())
        ->count();

    expect($insight['body'] ?? '')->toBe($expected)
        ->and($dashboard['kpis'][0]['hint'])->toBe(
            $expiredDrafts === 1 ? '1 com validade vencida' : $expiredDrafts.' com validade vencida',
        );
});

test('propostas vencidas aparecem como propostas', function () {
    actingAsTenantUser();

    CommercialDocument::query()->create([
        'type' => CommercialDocumentType::Proposal,
        'number' => 'PRO-QA-LATE',
        'status' => 'draft',
        'issue_date' => now()->subMonth()->toDateString(),
        'valid_until' => now()->subDay()->toDateString(),
        'subtotal' => 10,
        'total' => 10,
    ]);

    $expired = CommercialDocument::query()
        ->where('type', CommercialDocumentType::Proposal)
        ->whereIn('status', ['draft', 'pending'])
        ->whereNotNull('valid_until')
        ->whereDate('valid_until', '<', now()->toDateString())
        ->count();

    $dashboard = app(CommercialListDashboard::class)->proposals();
    $insight = collect($dashboard['insights'])->firstWhere('title', 'Validade vencida');
    $expected = $expired === 1
        ? '1 proposta em aberto ou pendente já passou da validade.'
        : $expired.' propostas em aberto ou pendentes já passaram da validade.';

    expect($insight['body'] ?? '')->toBe($expected);

    $proposals = $this->get(route('commercial.proposals.index'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Commercial/Rentals/Index')
            ->where('pipeline.kind', 'proposal')
            ->where('pipeline.title', 'Propostas')
            ->where('valueSummary.count_label', 'propostas')
            ->where('statusLabels.pending', 'Pendente')
            ->where('statusLabels.completed', StatusDefinitionJoin::labelFor(EntityType::CommercialDocument, 'completed'))
        );

    $proposalStatus = collect($proposals->original->getData()['page']['props']['tqlSchema']['values']['status'] ?? []);

    expect($proposalStatus->pluck('id')->all())->toBe(['draft', 'pending', 'approved', 'completed', 'cancelled'])
        ->and($proposalStatus->pluck('name')->all())->not->toContain('Aguardando aprovação', 'Reservada', 'Ativo');

    $negotiations = $this->get(route('commercial.negotiations.index'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('pipeline.kind', 'negotiation')
            ->where('pipeline.title', 'Negociações')
            ->where('valueSummary.count_label', 'negociações')
            ->where('statusLabels.pending', 'Pendente')
            // QA2-X-016: negociação convertida em proposta fica "completed" e precisa do rótulo.
            ->where('statusLabels.completed', StatusDefinitionJoin::labelFor(EntityType::CommercialDocument, 'completed'))
        );

    $negotiationStatus = collect($negotiations->original->getData()['page']['props']['tqlSchema']['values']['status'] ?? []);

    expect($negotiationStatus->pluck('id')->all())->toBe(['draft', 'pending', 'approved', 'completed', 'cancelled']);
});

test('contrato ativo com fim vencido aparece no painel', function () {
    actingAsTenantUser();

    CommercialDocument::query()->create([
        'type' => CommercialDocumentType::Rental,
        'number' => 'LOC-QA-CONTRACT-LATE',
        'status' => 'active',
        'start_date' => now()->subMonth()->toDateString(),
        'end_date' => now()->subDay()->toDateString(),
        'subtotal' => 10,
        'total' => 10,
    ]);

    $overdue = CommercialDocument::query()
        ->where('type', CommercialDocumentType::Rental)
        ->where('status', 'active')
        ->whereNotNull('end_date')
        ->whereDate('end_date', '<', now()->toDateString())
        ->count();

    $dashboard = app(CommercialListDashboard::class)->contracts();
    $insight = collect($dashboard['insights'])->firstWhere('title', 'Fim vencido');
    $expected = $overdue === 1
        ? '1 contrato ativo já passou da data de fim.'
        : $overdue.' contratos ativos já passaram da data de fim.';

    expect($insight['body'] ?? '')->toBe($expected)
        ->and($dashboard['kpis'][1]['hint'])->toContain('fim vencido');
});
