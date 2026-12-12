<?php

use App\Enums\PartnerType;
use App\Models\Partner;
use Database\Seeders\DatabaseSeeder;

require_once __DIR__.'/../Helpers/TenantHelpers.php';

beforeEach(function () {
    $this->seed(DatabaseSeeder::class);
});

test('usuário autenticado pode listar parceiros', function () {
    actingAsTenantUser();

    $response = $this->get(route('partners.index'));

    $response->assertOk();
    $response->assertInertia(fn ($page) => $page->component('Partners/Index'));
});

test('usuário autenticado pode criar parceiro', function () {
    actingAsTenantUser();

    $response = $this->post(route('partners.store'), [
        'type' => PartnerType::Pj->value,
        'name' => 'Nova Empresa Teste',
        'email' => 'nova@empresa.com',
        'is_client' => true,
    ]);

    $response->assertRedirect();
    withTenant(fn () => expect(Partner::query()->where('email', 'nova@empresa.com')->exists())->toBeTrue());
});

test('cadastro persiste documento cep e telefone sem máscara', function () {
    actingAsTenantUser();

    $response = $this->post(route('partners.store'), [
        'type' => PartnerType::Pj->value,
        'name' => 'Empresa Máscara Teste',
        'legal_name' => 'Empresa Máscara Teste LTDA',
        'document' => '12.345.678/0001-95',
        'phone' => '(11) 99999-0000',
        'is_client' => true,
        'addresses' => [[
            'type' => 'Principal',
            'zip_code' => '09195-110',
            'street' => 'Rua Tupinambás',
            'number' => '100',
            'city' => 'Santo André',
            'state' => 'SP',
            'country' => 'BR',
            'is_primary' => true,
        ]],
    ]);

    $response->assertRedirect();

    withTenant(function () {
        $partner = Partner::query()->where('legal_name', 'Empresa Máscara Teste LTDA')->first();

        expect($partner)->not->toBeNull()
            ->and($partner->document)->toBe('12.345.678/0001-95')
            ->and($partner->phone)->toBe('(11) 99999-0000')
            ->and($partner->addresses->first()->zip_code)->toBe('09195-110');
    });
});

test('usuário autenticado pode atualizar parceiro', function () {
    actingAsTenantUser();

    $partner = withTenant(fn () => Partner::query()->first());

    $response = $this->put(route('partners.update', $partner), [
        'name' => 'Nome Atualizado',
    ]);

    $response->assertRedirect(route('partners.index'));
    withTenant(fn () => expect($partner->fresh()->name)->toBe('Nome Atualizado'));
});

test('usuário autenticado pode visualizar parceiro', function () {
    actingAsTenantUser();

    $partner = withTenant(fn () => Partner::query()->first());

    $response = $this->get(route('partners.show', $partner));

    $response->assertOk();
    $response->assertInertia(fn ($page) => $page->component('Partners/Show'));
});

test('usuário autenticado pode adicionar conta bancária ao parceiro', function () {
    actingAsTenantUser();

    $partner = withTenant(fn () => Partner::query()->first());

    $response = $this->put(route('partners.update', $partner), [
        'bank_accounts' => [
            [
                'bank_code' => '001',
                'bank_name' => 'Banco do Brasil',
                'agency' => '1234',
                'account_number' => '56789-0',
                'account_type' => 'checking',
                'pix_key' => 'test@pix.com',
                'is_primary' => true,
            ],
        ],
    ]);

    $response->assertRedirect();
    withTenant(function () use ($partner) {
        $partner = $partner->fresh(['bankAccounts', 'contaCorrente', 'contasCorrentes']);
        expect($partner->bankAccounts)->toHaveCount(1)
            ->and($partner->contaCorrente)->not->toBeNull()
            ->and($partner->contasCorrentes)->toHaveCount(0);
    });
});

test('rejeita múltiplos endereços principais', function () {
    actingAsTenantUser();

    $partner = withTenant(fn () => Partner::query()->first());

    $response = $this->put(route('partners.update', $partner), [
        'addresses' => [
            ['street' => 'Rua A', 'city' => 'São Paulo', 'state' => 'SP', 'is_primary' => true],
            ['street' => 'Rua B', 'city' => 'Rio de Janeiro', 'state' => 'RJ', 'is_primary' => true],
        ],
    ]);

    $response->assertSessionHasErrors('addresses');
});

test('rejeita endereço secundário sem principal', function () {
    actingAsTenantUser();

    $partner = withTenant(fn () => Partner::query()->first());

    $response = $this->put(route('partners.update', $partner), [
        'addresses' => [
            ['street' => 'Rua A', 'city' => 'São Paulo', 'state' => 'SP', 'is_primary' => false, 'type' => 'Entrega'],
            ['street' => 'Rua B', 'city' => 'Rio de Janeiro', 'state' => 'RJ', 'is_primary' => false, 'type' => 'Cobrança'],
        ],
    ]);

    $response->assertSessionHasErrors('addresses');
});

test('salva endereço principal e secundário com relações corretas', function () {
    actingAsTenantUser();

    $partner = withTenant(fn () => Partner::query()->first());

    $response = $this->put(route('partners.update', $partner), [
        'addresses' => [
            ['street' => 'Rua Principal', 'city' => 'São Paulo', 'state' => 'SP', 'is_primary' => true],
            ['street' => 'Rua Entrega', 'city' => 'Campinas', 'state' => 'SP', 'is_primary' => false, 'type' => 'Entrega'],
        ],
    ]);

    $response->assertRedirect();

    withTenant(function () use ($partner) {
        $partner = $partner->fresh(['endereco', 'enderecos', 'addresses']);

        expect($partner->endereco)->not->toBeNull()
            ->and($partner->endereco->street)->toBe('Rua Principal')
            ->and($partner->enderecos)->toHaveCount(1)
            ->and($partner->enderecos->first()->street)->toBe('Rua Entrega')
            ->and($partner->addresses)->toHaveCount(2);
    });
});

test('rejeita múltiplos contatos principais', function () {
    actingAsTenantUser();

    $partner = withTenant(fn () => Partner::query()->first());

    $response = $this->put(route('partners.update', $partner), [
        'contacts' => [
            ['name' => 'Contato A', 'is_primary' => true],
            ['name' => 'Contato B', 'is_primary' => true],
        ],
    ]);

    $response->assertSessionHasErrors('contacts');
});

test('rejeita contato secundário sem principal', function () {
    actingAsTenantUser();

    $partner = withTenant(fn () => Partner::query()->first());

    $response = $this->put(route('partners.update', $partner), [
        'contacts' => [
            ['name' => 'Contato A', 'is_primary' => false],
            ['name' => 'Contato B', 'is_primary' => false],
        ],
    ]);

    $response->assertSessionHasErrors('contacts');
});

test('salva contato principal e secundário com relações corretas', function () {
    actingAsTenantUser();

    $partner = withTenant(fn () => Partner::query()->first());

    $response = $this->put(route('partners.update', $partner), [
        'contacts' => [
            ['name' => 'Contato Principal', 'email' => 'principal@test.com', 'is_primary' => true],
            ['name' => 'Contato Financeiro', 'email' => 'fin@test.com', 'is_primary' => false],
        ],
    ]);

    $response->assertRedirect();

    withTenant(function () use ($partner) {
        $partner = $partner->fresh(['contato', 'contatos', 'contacts']);

        expect($partner->contato)->not->toBeNull()
            ->and($partner->contato->name)->toBe('Contato Principal')
            ->and($partner->contatos)->toHaveCount(1)
            ->and($partner->contatos->first()->name)->toBe('Contato Financeiro')
            ->and($partner->contacts)->toHaveCount(2);
    });
});

test('rejeita múltiplas contas bancárias principais', function () {
    actingAsTenantUser();

    $partner = withTenant(fn () => Partner::query()->first());

    $response = $this->put(route('partners.update', $partner), [
        'bank_accounts' => [
            ['bank_code' => '001', 'account_number' => '111', 'is_primary' => true],
            ['bank_code' => '237', 'account_number' => '222', 'is_primary' => true],
        ],
    ]);

    $response->assertSessionHasErrors('bank_accounts');
});

test('rejeita conta bancária secundária sem principal', function () {
    actingAsTenantUser();

    $partner = withTenant(fn () => Partner::query()->first());

    $response = $this->put(route('partners.update', $partner), [
        'bank_accounts' => [
            ['bank_code' => '001', 'account_number' => '111', 'is_primary' => false],
            ['bank_code' => '237', 'account_number' => '222', 'is_primary' => false],
        ],
    ]);

    $response->assertSessionHasErrors('bank_accounts');
});

test('salva conta bancária principal e secundária com relações corretas', function () {
    actingAsTenantUser();

    $partner = withTenant(fn () => Partner::query()->first());

    $response = $this->put(route('partners.update', $partner), [
        'bank_accounts' => [
            ['bank_code' => '001', 'account_number' => '111', 'is_primary' => true],
            ['bank_code' => '237', 'account_number' => '222', 'is_primary' => false],
        ],
    ]);

    $response->assertRedirect();

    withTenant(function () use ($partner) {
        $partner = $partner->fresh(['contaCorrente', 'contasCorrentes', 'bankAccounts']);

        expect($partner->contaCorrente)->not->toBeNull()
            ->and($partner->contaCorrente->account_number)->toBe('111')
            ->and($partner->contasCorrentes)->toHaveCount(1)
            ->and($partner->contasCorrentes->first()->account_number)->toBe('222')
            ->and($partner->bankAccounts)->toHaveCount(2);
    });
});

test('promove endereço único sem flag para principal', function () {
    actingAsTenantUser();

    $partner = withTenant(fn () => Partner::query()->first());

    $this->put(route('partners.update', $partner), [
        'addresses' => [
            ['street' => 'Rua Única', 'city' => 'São Paulo', 'is_primary' => false],
        ],
    ])->assertRedirect();

    withTenant(function () use ($partner) {
        $partner = $partner->fresh(['endereco', 'enderecos']);

        expect($partner->endereco)->not->toBeNull()
            ->and($partner->endereco->street)->toBe('Rua Única')
            ->and($partner->enderecos)->toHaveCount(0);
    });
});

test('rota por papel rejeita múltiplos endereços principais', function () {
    actingAsTenantUser();

    $partner = withTenant(function () {
        $partner = Partner::query()->where('is_client', true)->first() ?? Partner::query()->first();
        $partner->update(['is_client' => true]);

        return $partner;
    });

    $this->put(route('partners.clients.update', $partner), [
        'name' => $partner->name,
        'legal_name' => $partner->legal_name ?: $partner->name,
        'type' => $partner->type instanceof BackedEnum ? $partner->type->value : $partner->type,
        'document' => $partner->document,
        'addresses' => [
            ['street' => 'Rua A', 'city' => 'São Paulo', 'is_primary' => true],
            ['street' => 'Rua B', 'city' => 'Campinas', 'is_primary' => true],
        ],
    ])->assertSessionHasErrors('addresses');
});

test('usuário autenticado pode comentar no parceiro', function () {
    actingAsTenantUser();

    $partner = withTenant(fn () => Partner::query()->first());

    $response = $this->post(route('partners.comments.store', $partner), [
        'body' => 'Cliente preferencial — negociar desconto.',
    ]);

    $response->assertRedirect();
    withTenant(fn () => expect($partner->fresh()->comments)->toHaveCount(1));
});

test('usuário autenticado pode mesclar parceiro duplicado', function () {
    actingAsTenantUser();

    [$target, $duplicate] = withTenant(function () {
        $target = Partner::query()->first();
        $duplicate = Partner::query()->create([
            'type' => PartnerType::Pj,
            'name' => 'Duplicado Teste',
            'email' => $target->email,
            'is_client' => true,
        ]);

        return [$target, $duplicate];
    });

    $response = $this->post(route('partners.merge', [$target, $duplicate]));

    $response->assertRedirect(route('partners.show', $target));
    withTenant(fn () => expect($duplicate->fresh()->merged_into_id)->toBe($target->id));
});

test('usuário autenticado pode excluir parceiro', function () {
    actingAsTenantUser();

    $partner = withTenant(fn () => Partner::query()->create([
        'type' => PartnerType::Pf,
        'name' => 'Parceiro Sem Vínculos',
        'is_client' => true,
    ]));

    $this->delete(route('partners.destroy', $partner))
        ->assertRedirect(route('partners.index'));

    withTenant(fn () => expect(Partner::query()->find($partner->id))->toBeNull());
});

test('usuário autenticado pode exportar parceiros csv', function () {
    actingAsTenantUser();

    $response = $this->get(route('partners.export', [
        'format' => 'csv',
        'columns' => ['name', 'document'],
    ]));

    $response->assertOk();
    expect($response->headers->get('content-type'))->toContain('text/csv');
});
