<?php

use App\Models\CommercialDocument;
use App\Models\Partner;
use App\Models\Product;
use App\Models\Warehouse;
use Database\Seeders\DatabaseSeeder;

require_once __DIR__.'/../../Helpers/TenantHelpers.php';

beforeEach(function () {
    $this->seed(DatabaseSeeder::class);
    $this->travelTo('2026-12-12 10:00:00');
    actingAsTenantUser();
});

/**
 * @return array<string, mixed>
 */
function rentalPayloadWithoutBilling(): array
{
    return [
        'partner_id' => Partner::query()->where('is_client', true)->value('id'),
        'warehouse_id' => Warehouse::query()->where('active', true)->value('id'),
        'start_date' => '2026-12-13',
        'end_date' => '2027-01-11',
        'items' => [['product_id' => Product::query()->where('rental_enabled', true)->where('is_service', false)->value('id'), 'quantity' => 1, 'unit_price' => 100]],
    ];
}

test('locação criada pela rota sem cobrança recebe a mesma programação padrão do formulário e o primeiro ciclo', function () {
    $existing = CommercialDocument::query()->pluck('id');

    $this->post(route('commercial.rentals.store'), rentalPayloadWithoutBilling())->assertSessionHasNoErrors();

    $rental = CommercialDocument::query()->where('type', 'rental')->whereNotIn('id', $existing)->with('billingCycles')->sole();

    expect($rental->metadata['billing_next_due_date'])->toBe('2027-01-11')
        ->and($rental->metadata['billing_frequency'])->toBe('1 month')
        ->and($rental->billingCycles)->toHaveCount(1)
        // Lote B (2026-12-14): o ciclo segue a vigência (13/12–11/01, 30 dias) e vence no dia seguinte ao fim.
        ->and($rental->billingCycles->first()->period_end->toDateString())->toBe('2027-01-11')
        ->and($rental->billingCycles->first()->due_date->toDateString())->toBe('2027-01-12');
});

test('locação com vencimento enviado vazio fica sem programação de cobrança', function () {
    $existing = CommercialDocument::query()->pluck('id');

    $this->post(route('commercial.rentals.store'), [...rentalPayloadWithoutBilling(), 'billing_next_due_date' => ''])->assertSessionHasNoErrors();

    $rental = CommercialDocument::query()->where('type', 'rental')->whereNotIn('id', $existing)->with('billingCycles')->sole();

    expect($rental->metadata['billing_next_due_date'] ?? null)->toBeNull()
        ->and($rental->billingCycles)->toHaveCount(0);
});

test('documento criado sem filial assume a filial do depósito, como o formulário da tela', function () {
    $existing = CommercialDocument::query()->pluck('id');
    $payload = rentalPayloadWithoutBilling();

    $this->post(route('commercial.rentals.store'), $payload)->assertSessionHasNoErrors();

    $rental = CommercialDocument::query()->where('type', 'rental')->whereNotIn('id', $existing)->sole();

    expect($rental->branch_id)->not->toBeNull()
        ->toBe(Warehouse::query()->whereKey($payload['warehouse_id'])->value('branch_id'));
});

test('edição do rascunho sem os campos de cobrança mantém a programação gravada', function () {
    $existing = CommercialDocument::query()->pluck('id');
    $payload = rentalPayloadWithoutBilling();
    $this->post(route('commercial.rentals.store'), [...$payload, 'usage_location' => 'Obra Centro'])->assertSessionHasNoErrors();
    $rental = CommercialDocument::query()->where('type', 'rental')->whereNotIn('id', $existing)->sole();
    $rental->update(['status' => 'draft']);

    $this->put(route('commercial.rentals.update', $rental), $payload)->assertSessionHasNoErrors();

    expect($rental->fresh()->metadata['billing_next_due_date'])->toBe('2027-01-11')
        ->and($rental->fresh()->metadata['usage_location'])->toBe('Obra Centro');
});

test('edição do rascunho refaz o ciclo pendente com o novo período e o novo valor', function () {
    $existing = CommercialDocument::query()->pluck('id');
    $payload = rentalPayloadWithoutBilling();
    $this->post(route('commercial.rentals.store'), $payload)->assertSessionHasNoErrors();
    $rental = CommercialDocument::query()->where('type', 'rental')->whereNotIn('id', $existing)->sole();
    $rental->update(['status' => 'draft']);
    $payload['items'][0]['unit_price'] = 250;

    $payload['end_date'] = '2027-01-05';

    $this->put(route('commercial.rentals.update', $rental), [...$payload, 'billing_next_due_date' => '2027-01-05'])->assertSessionHasNoErrors();

    $cycles = $rental->fresh()->billingCycles;

    // Lote B (2026-12-14): o vencimento acompanha o período editado (fim 05/01 → vence 06/01), não a data digitada.
    expect($cycles)->toHaveCount(1)
        ->and($cycles->first()->due_date->toDateString())->toBe('2027-01-06')
        ->and((float) $cycles->first()->amount)->toBe((float) $rental->fresh()->total)
        ->and((float) $rental->fresh()->total)->toBeGreaterThan(100.0);
});

test('locação em andamento sem ciclos recebe programação de cobrança e o primeiro ciclo', function () {
    $existing = CommercialDocument::query()->pluck('id');
    $this->post(route('commercial.rentals.store'), [...rentalPayloadWithoutBilling(), 'billing_next_due_date' => ''])->assertSessionHasNoErrors();
    $rental = CommercialDocument::query()->where('type', 'rental')->whereNotIn('id', $existing)->sole();
    $rental->update(['status' => 'active']);

    $this->put(route('commercial.rentals.billing-schedule', $rental), ['billing_next_due_date' => '2027-01-10', 'billing_frequency' => '1 month'])
        ->assertSessionHasNoErrors();

    $cycles = $rental->fresh()->billingCycles;

    // Lote B (2026-12-14): a programação liga a cobrança; o ciclo segue a vigência (13/12–11/01) e vence em 12/01.
    expect($cycles)->toHaveCount(1)
        ->and($cycles->first()->due_date->toDateString())->toBe('2027-01-12')
        ->and($rental->fresh()->metadata['billing_frequency'])->toBe('1 month');
});

test('programação de cobrança é recusada em locação que já tem ciclos ou ainda está em rascunho', function () {
    $existing = CommercialDocument::query()->pluck('id');
    $this->post(route('commercial.rentals.store'), rentalPayloadWithoutBilling())->assertSessionHasNoErrors();
    $rental = CommercialDocument::query()->where('type', 'rental')->whereNotIn('id', $existing)->sole();

    $rental->update(['status' => 'active']);
    $this->put(route('commercial.rentals.billing-schedule', $rental), ['billing_next_due_date' => '2027-02-10'])
        ->assertSessionHasErrors(['billing_next_due_date' => 'A locação já tem ciclos de cobrança. Ajuste-os na tela de faturamento.']);

    $rental->billingCycles()->delete();
    $rental->update(['status' => 'draft']);
    $this->put(route('commercial.rentals.billing-schedule', $rental), ['billing_next_due_date' => '2027-02-10'])
        ->assertSessionHasErrors(['billing_next_due_date' => 'Rascunho: defina a cobrança editando a locação.']);

    expect($rental->fresh()->billingCycles)->toHaveCount(0);
});
