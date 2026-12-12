<?php

use App\Enums\FiscalDocumentType;
use App\Models\BillingCycle;
use App\Models\Branch;
use App\Models\CommercialDocument;
use App\Models\ContractTemplate;
use App\Models\FinancialTitle;
use App\Models\FiscalDocument;
use App\Models\FiscalDocumentItem;
use App\Models\Partner;
use Database\Seeders\DatabaseSeeder;

require_once __DIR__.'/../Helpers/TenantHelpers.php';

beforeEach(function () {
    $this->seed(DatabaseSeeder::class);
});

test('onda 4: usuário autenticado pode listar documentos fiscais', function () {
    actingAsTenantUser();

    $response = $this->get(route('fiscal.documents.index'));

    $response->assertOk();
    $response->assertInertia(fn ($page) => $page
        ->component('Fiscal/Documents/Index')
        ->has('dashboard.kpis', 4)
        ->where('dashboard.kpis.0.filter', 'status = "draft"')
        ->where('dashboard.kpis.2.filter', 'status = "authorized"')
        ->has('dashboard.charts', 2)
        ->has('dashboard.charts.1.categories', 14)
        ->has('dashboard.insights')
    );
});

test('onda 4: criação manual de documento fiscal está bloqueada', function () {
    actingAsTenantUser();

    $countBefore = withTenant(fn () => FiscalDocument::query()->count());

    $this->get(route('fiscal.documents.create'))->assertForbidden();

    $this->post(route('fiscal.documents.store'), [
        'type' => FiscalDocumentType::Nfe->value,
        'total' => 1500.00,
        'issue_date' => now()->toDateString(),
    ])->assertForbidden();

    expect(withTenant(fn () => FiscalDocument::query()->count()))->toBe($countBefore);
});

test('onda 4: usuário autenticado pode emitir documento fiscal', function () {
    actingAsTenantUser();

    $document = FiscalDocument::query()->create([
        'type' => FiscalDocumentType::Nfe,
        'status' => 'draft',
        'subtotal' => 100,
        'total' => 100,
        'gross_amount' => 100,
        'model' => '55',
        'branch_id' => Branch::query()->first()?->id,
        'partner_id' => Partner::query()->where('is_client', true)->first()?->id,
        'tax_snapshot' => ['cfop' => '5102', 'reform' => ['cst' => '000', 'class_trib' => '000001']],
    ]);

    FiscalDocumentItem::query()->create([
        'fiscal_document_id' => $document->id,
        'description' => 'Item teste',
        'quantity' => 1,
        'unit_price' => 100,
        'total' => 100,
        'ncm' => '60063210',
        'cfop' => '5102',
    ]);

    $response = $this->post(route('fiscal.documents.emit', $document->fresh()));

    $response->assertRedirect();
    expect($document->fresh()->status)->toBeIn(['authorized', 'pending', 'rejected']);
});

test('onda 4: usuário autenticado pode listar faturamento', function () {
    actingAsTenantUser();

    $response = $this->get(route('fiscal.billing.index'));

    $response->assertOk();
    $response->assertInertia(fn ($page) => $page
        ->component('Fiscal/Billing/Index')
        ->has('cycles')
        ->has('dashboard.kpis', 4)
        ->where('dashboard.kpis.0.filter', 'status = "pending" AND billable = true')
        ->where('dashboard.kpis.3.filter', 'status = "invoiced"')
        ->has('dashboard.charts', 2)
        ->has('dashboard.charts.1.categories', 14)
        ->has('dashboard.insights')
    );
});

test('onda 4: usuário autenticado pode gerar título a partir de ciclo', function () {
    actingAsTenantUser();

    $cycle = BillingCycle::query()->first();
    expect($cycle)->not->toBeNull();
    $cycle->update(['status' => 'pending']);

    $response = $this->post(route('fiscal.billing.generate', $cycle));

    $response->assertRedirect();
    expect(FinancialTitle::query()->where('billing_cycle_id', $cycle->id)->exists())->toBeTrue();
    expect($cycle->fresh()->status)->toBe('invoiced');
});

test('onda 4: usuário autenticado pode listar modelos de contrato', function () {
    actingAsTenantUser();

    $response = $this->get(route('fiscal.contract-templates.index'));

    $response->assertOk();
    $response->assertInertia(fn ($page) => $page->component('Fiscal/ContractTemplates/Index'));
});

test('onda 4: usuário autenticado pode criar modelo de contrato', function () {
    actingAsTenantUser();

    $response = $this->post(route('fiscal.contract-templates.store'), [
        'name' => 'Contrato Teste',
        'type' => 'rental',
        'content' => 'Conteúdo stub',
        'active' => true,
    ]);

    $response->assertRedirect();
    expect(ContractTemplate::query()->where('name', 'Contrato Teste')->exists())->toBeTrue();
});

test('onda 4: usuário autenticado pode visualizar contrato com stub', function () {
    actingAsTenantUser();

    $contract = CommercialDocument::query()->where('type', 'rental')->first();
    expect($contract)->not->toBeNull();

    $response = $this->get(route('fiscal.contracts.show', $contract));

    $response->assertOk();
    $response->assertInertia(fn ($page) => $page
        ->component('Fiscal/Contracts/Show')
        ->has('generatedStub')
    );

    $this->get(route('fiscal.contracts.index', [
        '_modal' => 'show',
        '_record' => $contract->id,
    ]))->assertOk()->assertInertia(fn ($page) => $page
        ->component('Fiscal/Contracts/Index')
        ->where('modalProps.contract.id', $contract->id)
        ->has('dashboard.kpis', 4)
        ->has('dashboard.charts', 2)
        ->has('dashboard.charts.1.categories', 14)
        ->has('dashboard.insights')
        ->where('tqlSchema.values.status', function ($values) {
            $ids = collect($values)->pluck('id');

            return $ids->contains('reserved')
                && $ids->contains('approved')
                && $ids->contains('active')
                && $ids->contains('draft');
        })
    );

    $this->get(route('fiscal.contracts.index', ['view' => 'kanban']))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('kanban.columns', function ($columns) {
                $keys = collect($columns)->pluck('key');

                return $keys->contains('reserved') && $keys->contains('approved');
            })
        );
});
