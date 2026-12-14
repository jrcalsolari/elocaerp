<?php

use App\Enums\CommercialDocumentStatus;
use App\Models\BillingCycle;
use App\Models\CommercialDocument;
use App\Models\FinancialSettlement;
use App\Models\FinancialTitle;
use App\Models\FiscalDocument;
use App\Models\Product;
use App\Models\ReturnEntry;
use App\Models\Shipment;
use Database\Seeders\DatabaseSeeder;
use Laravel\Passport\Passport;

require_once __DIR__.'/../Helpers/TenantHelpers.php';

beforeEach(function () {
    $this->seed(DatabaseSeeder::class);
});

test('usuário autenticado pode cancelar documento comercial em rascunho', function () {
    actingAsTenantUser();

    $document = withTenant(fn () => CommercialDocument::query()->create([
        'type' => 'quotation',
        'status' => CommercialDocumentStatus::Draft->value,
        'total' => 100,
    ]));

    $this->post(route('commercial.documents.cancel', $document))
        ->assertRedirect()
        ->assertSessionHas('success');

    withTenant(function () use ($document) {
        $fresh = CommercialDocument::query()->find($document->id);
        expect($fresh)->not->toBeNull();
        expect($fresh->status)->toBe(CommercialDocumentStatus::Cancelled->value);
    });
});

test('usuário autenticado não pode cancelar documento comercial concluído', function () {
    actingAsTenantUser();

    $document = withTenant(fn () => CommercialDocument::query()->create([
        'type' => 'quotation',
        'status' => CommercialDocumentStatus::Completed->value,
        'total' => 100,
    ]));

    $this->post(route('commercial.documents.cancel', $document), ['reason' => 'Teste de cancelamento'])
        ->assertRedirect()
        ->assertSessionHasErrors('cancel');

    withTenant(function () use ($document) {
        expect(CommercialDocument::query()->find($document->id)?->status)
            ->toBe(CommercialDocumentStatus::Completed->value);
    });
});

test('usuário autenticado não pode cancelar documento com fiscal autorizado', function () {
    actingAsTenantUser();

    $document = withTenant(fn () => CommercialDocument::query()->create([
        'type' => 'sale',
        'status' => CommercialDocumentStatus::Active->value,
        'total' => 500,
    ]));

    withTenant(fn () => FiscalDocument::query()->create([
        'type' => 'nfe',
        'status' => 'authorized',
        'commercial_document_id' => $document->id,
        'total' => 500,
    ]));

    $this->post(route('commercial.documents.cancel', $document), ['reason' => 'Teste de cancelamento'])
        ->assertRedirect()
        ->assertSessionHasErrors('cancel');
});

test('usuário autenticado não pode cancelar locação com produtos enviados pendentes de devolução', function () {
    actingAsTenantUser();

    $document = withTenant(fn () => CommercialDocument::query()->create([
        'type' => 'rental',
        'status' => CommercialDocumentStatus::Active->value,
        'total' => 200,
    ]));

    $product = withTenant(fn () => Product::query()->first());

    withTenant(function () use ($document, $product) {
        $shipment = Shipment::query()->create([
            'commercial_document_id' => $document->id,
            'status' => 'shipped',
        ]);

        $shipment->items()->create([
            'product_id' => $product->id,
            'quantity' => 2,
        ]);
    });

    $this->post(route('commercial.documents.cancel', $document), ['reason' => 'Cliente desistiu da obra'])
        ->assertRedirect()
        ->assertSessionHasErrors('cancel');

    withTenant(fn () => expect(CommercialDocument::query()->find($document->id)?->status)
        ->toBe(CommercialDocumentStatus::Active->value));
});

test('usuário autenticado pode cancelar locação com envio apenas agendado', function () {
    actingAsTenantUser();

    $document = withTenant(fn () => CommercialDocument::query()->create([
        'type' => 'rental',
        'status' => CommercialDocumentStatus::Active->value,
        'total' => 200,
    ]));

    withTenant(fn () => Shipment::query()->create([
        'commercial_document_id' => $document->id,
        'status' => 'scheduled',
    ]));

    $this->post(route('commercial.documents.cancel', $document), ['reason' => 'Cliente desistiu da obra'])
        ->assertRedirect()
        ->assertSessionHas('success');

    withTenant(fn () => expect(CommercialDocument::query()->find($document->id)?->status)
        ->toBe(CommercialDocumentStatus::Cancelled->value));
});

test('usuário autenticado pode cancelar locação mesmo com título financeiro pago', function () {
    actingAsTenantUser();

    $document = withTenant(fn () => CommercialDocument::query()->create([
        'type' => 'rental',
        'status' => CommercialDocumentStatus::Active->value,
        'total' => 1050,
    ]));

    $title = withTenant(fn () => FinancialTitle::query()->create([
        'type' => 'receivable',
        'status' => 'paid',
        'amount' => 1050,
        'paid_amount' => 1050,
        'due_date' => now()->addDays(10),
        'commercial_document_id' => $document->id,
        'description' => 'Locação paga',
    ]));

    $this->post(route('commercial.documents.cancel', $document), ['reason' => 'Cliente desistiu da obra'])
        ->assertRedirect()
        ->assertSessionHas('success');

    withTenant(function () use ($document, $title) {
        expect(CommercialDocument::query()->find($document->id)?->status)
            ->toBe(CommercialDocumentStatus::Cancelled->value);
        expect(FinancialTitle::query()->find($title->id)?->status)->toBe('paid');
    });
});

test('usuário autenticado pode cancelar locação após devolução total dos produtos enviados', function () {
    actingAsTenantUser();

    $document = withTenant(fn () => CommercialDocument::query()->create([
        'type' => 'rental',
        'status' => CommercialDocumentStatus::Active->value,
        'total' => 200,
    ]));

    $product = withTenant(fn () => Product::query()->first());

    withTenant(function () use ($document, $product) {
        $shipment = Shipment::query()->create([
            'commercial_document_id' => $document->id,
            'status' => 'shipped',
        ]);
        $shipment->items()->create([
            'product_id' => $product->id,
            'quantity' => 2,
        ]);

        $return = ReturnEntry::query()->create([
            'commercial_document_id' => $document->id,
            'status' => 'received',
        ]);
        $return->items()->create([
            'product_id' => $product->id,
            'quantity' => 2,
        ]);
    });

    $this->post(route('commercial.documents.cancel', $document), ['reason' => 'Cliente desistiu da obra'])
        ->assertRedirect()
        ->assertSessionHas('success');
});

test('usuário autenticado não pode cancelar documento com envio em andamento', function () {
    actingAsTenantUser();

    $document = withTenant(fn () => CommercialDocument::query()->create([
        'type' => 'sale',
        'status' => CommercialDocumentStatus::Active->value,
        'total' => 200,
    ]));

    withTenant(fn () => Shipment::query()->create([
        'commercial_document_id' => $document->id,
        'status' => 'scheduled',
    ]));

    $this->post(route('commercial.documents.cancel', $document), ['reason' => 'Teste de cancelamento'])
        ->assertRedirect()
        ->assertSessionHasErrors('cancel');
});

test('usuário autenticado pode cancelar documentos comerciais em massa', function () {
    actingAsTenantUser();

    $ids = withTenant(function () {
        $a = CommercialDocument::query()->create([
            'type' => 'quotation',
            'status' => CommercialDocumentStatus::Draft->value,
            'total' => 10,
        ]);
        $b = CommercialDocument::query()->create([
            'type' => 'quotation',
            'status' => CommercialDocumentStatus::Pending->value,
            'total' => 20,
        ]);

        return [$a->id, $b->id];
    });

    $this->post(route('commercial.documents.bulk-cancel'), ['ids' => $ids])
        ->assertRedirect()
        ->assertSessionHas('success');

    withTenant(function () use ($ids) {
        $statuses = CommercialDocument::query()->whereIn('id', $ids)->pluck('status')->all();
        expect($statuses)->each->toBe(CommercialDocumentStatus::Cancelled->value);
    });
});

test('usuário autenticado pode cancelar título financeiro em aberto', function () {
    actingAsTenantUser();

    $title = withTenant(fn () => FinancialTitle::query()->create([
        'type' => 'receivable',
        'status' => 'open',
        'amount' => 150,
        'due_date' => now()->addDays(7),
    ]));

    $this->post(route('financial.titles.cancel', $title))
        ->assertRedirect()
        ->assertSessionHas('success');

    withTenant(function () use ($title) {
        $fresh = FinancialTitle::query()->find($title->id);
        expect($fresh)->not->toBeNull();
        expect($fresh->status)->toBe('cancelled');
    });
});

test('usuário autenticado não pode cancelar título financeiro pago', function () {
    actingAsTenantUser();

    $title = withTenant(fn () => FinancialTitle::query()->create([
        'type' => 'payable',
        'status' => 'paid',
        'amount' => 80,
        'paid_amount' => 80,
        'due_date' => now()->addDays(3),
    ]));

    $this->post(route('financial.titles.cancel', $title))
        ->assertRedirect()
        ->assertSessionHasErrors('cancel');
});

test('usuário autenticado não pode cancelar título com baixa financeira', function () {
    actingAsTenantUser();

    $title = withTenant(fn () => FinancialTitle::query()->create([
        'type' => 'receivable',
        'status' => 'open',
        'amount' => 200,
        'due_date' => now()->addDays(5),
    ]));

    withTenant(fn () => FinancialSettlement::query()->create([
        'financial_title_id' => $title->id,
        'amount' => 50,
        'settled_at' => now(),
    ]));

    $this->post(route('financial.titles.cancel', $title))
        ->assertRedirect()
        ->assertSessionHasErrors('cancel');
});

test('usuário autenticado não pode cancelar título gerado por documento comercial', function () {
    actingAsTenantUser();

    $document = withTenant(fn () => CommercialDocument::query()->create([
        'type' => 'rental',
        'status' => CommercialDocumentStatus::Active->value,
        'total' => 500,
    ]));

    $title = withTenant(fn () => FinancialTitle::query()->create([
        'type' => 'receivable',
        'status' => 'open',
        'amount' => 500,
        'due_date' => now()->addDays(10),
        'commercial_document_id' => $document->id,
    ]));

    $this->post(route('financial.titles.cancel', $title))
        ->assertRedirect()
        ->assertSessionHasErrors('cancel');

    withTenant(fn () => expect(FinancialTitle::query()->find($title->id)?->status)->toBe('open'));
});

test('cancelar documento comercial cancela títulos em aberto vinculados', function () {
    actingAsTenantUser();

    $document = withTenant(fn () => CommercialDocument::query()->create([
        'type' => 'quotation',
        'status' => CommercialDocumentStatus::Draft->value,
        'total' => 300,
    ]));

    $title = withTenant(fn () => FinancialTitle::query()->create([
        'type' => 'receivable',
        'status' => 'open',
        'amount' => 300,
        'due_date' => now()->addDays(10),
        'commercial_document_id' => $document->id,
    ]));

    $this->post(route('commercial.documents.cancel', $document))
        ->assertRedirect()
        ->assertSessionHas('success');

    withTenant(function () use ($document, $title) {
        $freshDocument = CommercialDocument::query()->find($document->id);
        $documentStatus = $freshDocument?->status instanceof CommercialDocumentStatus
            ? $freshDocument->status->value
            : (string) $freshDocument?->status;

        expect($documentStatus)->toBe(CommercialDocumentStatus::Cancelled->value);
        expect(FinancialTitle::query()->find($title->id)?->status)->toBe('cancelled');
    });
});

test('api destroy de documento comercial cancela em vez de excluir', function () {
    $user = actingAsTenantUser();
    Passport::actingAs($user);

    $document = withTenant(fn () => CommercialDocument::query()->create([
        'type' => 'quotation',
        'status' => CommercialDocumentStatus::Draft->value,
        'total' => 50,
    ]));

    $this->deleteJson("/api/v1/commercial-documents/{$document->id}")
        ->assertNoContent();

    withTenant(function () use ($document) {
        expect(CommercialDocument::query()->find($document->id))->not->toBeNull();
        expect(CommercialDocument::query()->find($document->id)->status)
            ->toBe(CommercialDocumentStatus::Cancelled->value);
    });
});

test('cancelamento em massa inclui locação com ciclo faturado quando demais regras permitem', function () {
    actingAsTenantUser();

    [$rentalId, $freeId] = withTenant(function () {
        $rental = CommercialDocument::query()->create([
            'type' => 'rental',
            'status' => CommercialDocumentStatus::Active->value,
            'total' => 300,
        ]);

        BillingCycle::query()->create([
            'commercial_document_id' => $rental->id,
            'cycle_number' => 1,
            'period_start' => now()->startOfMonth(),
            'period_end' => now()->endOfMonth(),
            'due_date' => now()->addDays(10),
            'amount' => 100,
            'status' => 'invoiced',
        ]);

        $free = CommercialDocument::query()->create([
            'type' => 'quotation',
            'status' => CommercialDocumentStatus::Draft->value,
            'total' => 10,
        ]);

        return [$rental->id, $free->id];
    });

    $this->post(route('commercial.documents.bulk-cancel'), ['ids' => [$rentalId, $freeId], 'reason' => 'Cliente desistiu da obra'])
        ->assertRedirect()
        ->assertSessionHas('success');

    withTenant(function () use ($rentalId, $freeId) {
        expect(CommercialDocument::query()->find($rentalId)?->status)
            ->toBe(CommercialDocumentStatus::Cancelled->value);
        expect(CommercialDocument::query()->find($freeId)?->status)
            ->toBe(CommercialDocumentStatus::Cancelled->value);
    });
});
