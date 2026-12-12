<?php

use App\Enums\FinancialTitleType;
use App\Enums\FiscalDocumentType;
use App\Models\Branch;
use App\Models\FinancialAccount;
use App\Models\FinancialTitle;
use App\Models\FiscalDocument;
use App\Models\Partner;
use App\Models\PaymentMethod;
use Database\Seeders\DatabaseSeeder;

require_once __DIR__.'/../Helpers/TenantHelpers.php';

beforeEach(function () {
    $this->seed(DatabaseSeeder::class);
});

test('usuário autenticado pode baixar títulos em lote com conta e forma', function () {
    actingAsTenantUser();

    $account = FinancialAccount::query()->first();
    $method = PaymentMethod::query()->first();

    $first = FinancialTitle::query()->create([
        'type' => FinancialTitleType::Receivable->value,
        'status' => 'open',
        'description' => 'Lote A',
        'amount' => 80,
        'due_date' => now()->addDays(3)->toDateString(),
    ]);

    $second = FinancialTitle::query()->create([
        'type' => FinancialTitleType::Receivable->value,
        'status' => 'open',
        'description' => 'Lote B',
        'amount' => 120,
        'due_date' => now()->addDays(4)->toDateString(),
    ]);

    $this->post(route('financial.settlements.bulk-store'), [
        'ids' => [$first->id, $second->id],
        'financial_account_id' => $account?->id,
        'payment_method_id' => $method?->id,
        'settled_at' => now()->toDateString(),
        'notes' => 'Baixa em lote com revisão',
    ])->assertRedirect()->assertSessionHas('success');

    expect($first->fresh()->status)->toBe('paid')
        ->and((float) $first->fresh()->paid_amount)->toBe(80.0)
        ->and($second->fresh()->status)->toBe('paid')
        ->and((float) $second->fresh()->paid_amount)->toBe(120.0);
});

test('baixa em lote sem títulos selecionados é rejeitada', function () {
    actingAsTenantUser();

    $this->post(route('financial.settlements.bulk-store'), [
        'ids' => [],
        'settled_at' => now()->toDateString(),
    ])->assertSessionHasErrors('ids');
});

test('inutilizar documento fiscal autorizado é bloqueado', function () {
    actingAsTenantUser();

    $document = FiscalDocument::query()->create([
        'type' => FiscalDocumentType::Nfe,
        'status' => 'authorized',
        'number' => '100',
        'series' => '1',
        'subtotal' => 50,
        'total' => 50,
        'gross_amount' => 50,
        'model' => '55',
        'branch_id' => Branch::query()->first()?->id,
        'partner_id' => Partner::query()->where('is_client', true)->first()?->id,
    ]);

    $this->post(route('fiscal.documents.inutilize', $document), [
        'justification' => 'Tentativa inválida em NF autorizada',
    ])->assertRedirect()->assertSessionHasErrors('justification');

    expect($document->fresh()->status)->toBe('authorized');
});

test('inutilizar rascunho fiscal registra evento com justificativa', function () {
    actingAsTenantUser();

    $document = FiscalDocument::query()->create([
        'type' => FiscalDocumentType::Nfe,
        'status' => 'draft',
        'number' => '101',
        'series' => '1',
        'subtotal' => 50,
        'total' => 50,
        'gross_amount' => 50,
        'model' => '55',
        'branch_id' => Branch::query()->first()?->id,
        'partner_id' => Partner::query()->where('is_client', true)->first()?->id,
    ]);

    $this->post(route('fiscal.documents.inutilize', $document), [
        'justification' => 'Número reservado e não utilizado',
    ])->assertRedirect()->assertSessionHas('success');

    expect($document->events()->where('event_type', 'inutilizacao')->exists())->toBeTrue();
});

test('cancelar documento fiscal exige justificativa mínima', function () {
    actingAsTenantUser();

    $document = FiscalDocument::query()->create([
        'type' => FiscalDocumentType::Nfe,
        'status' => 'authorized',
        'number' => '102',
        'series' => '1',
        'subtotal' => 50,
        'total' => 50,
        'gross_amount' => 50,
        'model' => '55',
        'protocol' => 'FAKE-PROT',
        'branch_id' => Branch::query()->first()?->id,
        'partner_id' => Partner::query()->where('is_client', true)->first()?->id,
    ]);

    $this->post(route('fiscal.documents.cancel', $document), [
        'reason' => 'curto',
    ])->assertSessionHasErrors('reason');

    $this->post(route('fiscal.documents.cancel', $document), [
        'reason' => 'Cancelamento de teste com texto suficiente',
    ])->assertRedirect()->assertSessionHas('success');

    expect($document->fresh()->status)->toBe('cancelled');
});

test('processar faturamento recorrente responde via http', function () {
    actingAsTenantUser();

    $this->post(route('fiscal.billing.process-recurring'))
        ->assertRedirect();
});

test('settings gerais rejeitam modo automático stub pela api do form', function () {
    actingAsTenantUser();

    $this->put(route('settings.general.update'), [
        'auto_emit_sale_nfe_mode' => '2',
        'auto_emit_service_order_nfse_mode' => '2',
    ])->assertSessionHasErrors(['auto_emit_sale_nfe_mode', 'auto_emit_service_order_nfse_mode']);
});
