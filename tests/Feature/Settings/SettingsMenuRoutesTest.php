<?php

use Database\Seeders\DatabaseSeeder;

require_once __DIR__.'/../../Helpers/TenantHelpers.php';

beforeEach(function () {
    $this->seed(DatabaseSeeder::class);
});

test('atalhos do menu configuracoes abrem telas existentes', function () {
    actingAsTenantUser();

    $this->get(route('settings.general.index'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page->component('Settings/General/Index'));

    $this->get(route('settings.payment-methods.index'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page->component('Settings/PaymentMethods/Index'));

    $this->get(route('settings.financial-accounts.index'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page->component('Settings/FinancialAccounts/Index'));

    $this->get(route('fiscal.tax-groups.index'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page->component('Fiscal/TaxGroups/Index'));
});

test('listagens principais do dia a dia abrem via rota', function () {
    actingAsTenantUser();

    $this->get(route('partners.clients.index'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page->component('Partners/RoleIndex'));

    $this->get(route('commercial.rentals.index'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page->component('Commercial/Rentals/Index'));

    $this->get(route('financial.titles.receivable'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page->component('Financial/Titles/Index'));

    $this->get(route('operation.tickets.index'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page->component('Operation/Tickets/Index'));
});
