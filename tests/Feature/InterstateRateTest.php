<?php

use App\Models\FiscalInterstateRate;
use Database\Seeders\DatabaseSeeder;

require_once __DIR__.'/../Helpers/TenantHelpers.php';

beforeEach(function () {
    $this->seed(DatabaseSeeder::class);
});

test('usuário autenticado pode listar alíquotas interestaduais no padrão de listagem', function () {
    actingAsTenantUser();

    $this->get(route('fiscal.interstate-rates.index'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Fiscal/InterstateRates/Index')
            ->has('rates.data')
            ->has('tqlSchema')
            ->has('fieldLabels')
            ->has('brazilianStates')
        );
});

test('usuário autenticado pode cadastrar alíquota interestadual', function () {
    actingAsTenantUser();

    $this->post(route('fiscal.interstate-rates.store'), [
        'origin_state' => 'SP',
        'dest_state' => 'SC',
        'rate_percent' => 12,
        'active' => true,
    ])->assertRedirect();

    $rate = FiscalInterstateRate::query()
        ->where('origin_state', 'SP')
        ->where('dest_state', 'SC')
        ->first();

    expect($rate)->not->toBeNull();
    expect((float) $rate->rate_percent)->toBe(12.0);
});

test('usuário autenticado pode atualizar alíquota interestadual', function () {
    actingAsTenantUser();

    $rate = FiscalInterstateRate::query()->updateOrCreate(
        ['origin_state' => 'GO', 'dest_state' => 'DF'],
        ['rate_percent' => 12, 'active' => true],
    );

    $this->put(route('fiscal.interstate-rates.update', $rate), [
        'origin_state' => 'GO',
        'dest_state' => 'DF',
        'rate_percent' => 7,
        'active' => true,
    ])->assertRedirect();

    expect((float) $rate->fresh()->rate_percent)->toBe(7.0);
});

test('não permite duplicar par de UFs', function () {
    actingAsTenantUser();

    FiscalInterstateRate::query()->updateOrCreate(
        ['origin_state' => 'SP', 'dest_state' => 'BA'],
        ['rate_percent' => 7, 'active' => true],
    );

    $this->post(route('fiscal.interstate-rates.store'), [
        'origin_state' => 'SP',
        'dest_state' => 'BA',
        'rate_percent' => 12,
        'active' => true,
    ])->assertSessionHasErrors('dest_state');
});
