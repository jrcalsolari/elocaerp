<?php

use Database\Seeders\DatabaseSeeder;

require_once __DIR__.'/../../Helpers/TenantHelpers.php';

beforeEach(function () {
    $this->seed(DatabaseSeeder::class);
});

test('listagem de clientes expõe createTabs enxuto sem engrossar lead', function () {
    actingAsTenantUser();

    $clients = $this->get(route('partners.clients.index'))
        ->assertOk()
        ->original->getData()['page']['props']['partnerRole']['fieldSchema'];

    expect($clients['createTabs'])->toBe(['dados', 'contatos', 'enderecos'])
        ->and($clients['tabs'])->toContain('fiscal')
        ->and($clients['tabs'])->toContain('foto')
        ->and($clients['tabs'])->toContain('anexos')
        ->and($clients['tabs'])->toContain('financeiro');

    $leads = $this->get(route('partners.leads.index'))
        ->assertOk()
        ->original->getData()['page']['props']['partnerRole']['fieldSchema'];

    expect($leads['createTabs'])->toBeNull()
        ->and($leads['tabs'])->toBe(['dados', 'contatos', 'enderecos', 'observacoes', 'extras'])
        ->and($leads['required'])->toBe(['legal_name'])
        ->and($leads['tabs'])->not->toContain('document');
});

test('fornecedor também usa create enxuto no mesmo formulário', function () {
    actingAsTenantUser();

    $schema = $this->get(route('partners.suppliers.index'))
        ->assertOk()
        ->original->getData()['page']['props']['partnerRole']['fieldSchema'];

    expect($schema['createTabs'])->toBe(['dados', 'contatos', 'enderecos'])
        ->and($schema['tabs'])->toContain('financeiro');
});
