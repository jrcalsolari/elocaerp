<?php

use Database\Seeders\DatabaseSeeder;

require_once __DIR__.'/../../Helpers/TenantHelpers.php';

beforeEach(function () {
    $this->seed(DatabaseSeeder::class);
});

test('filtro de contas financeiras oferece tipos em português', function () {
    actingAsTenantUser();

    $this->get(route('settings.financial-accounts.index'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('tqlSchema.values.type', function ($values) {
                $names = collect($values)->pluck('name')->all();

                return in_array('Banco', $names, true)
                    && in_array('Caixa', $names, true)
                    && ! in_array('bank', $names, true);
            }));
});

test('filtro de formas de pagamento oferece tipos em português', function () {
    actingAsTenantUser();

    $this->get(route('settings.payment-methods.index'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('tqlSchema.values.type', function ($values) {
                $names = collect($values)->pluck('name')->all();

                return in_array('Dinheiro', $names, true)
                    && in_array('PIX', $names, true)
                    && ! in_array('cash', $names, true);
            }));
});

test('filtro do plano de contas oferece tipos em português', function () {
    actingAsTenantUser();

    $this->get(route('settings.chart-of-accounts.index'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('tqlSchema.values.type', function ($values) {
                $names = collect($values)->pluck('name')->all();

                return in_array('Ativo', $names, true)
                    && in_array('Receita', $names, true);
            }));
});
