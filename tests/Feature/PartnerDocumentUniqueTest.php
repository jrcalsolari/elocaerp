<?php

use App\Enums\PartnerType;
use App\Models\Partner;
use Database\Seeders\DatabaseSeeder;

require_once __DIR__.'/../Helpers/TenantHelpers.php';

beforeEach(function () {
    $this->seed(DatabaseSeeder::class);
    actingAsTenantUser();
});

test('documento duplicado é rejeitado no cadastro', function () {
    $document = '55666777000181';

    Partner::query()->where('document_digits', $document)->delete();
    Partner::query()->create([
        'type' => PartnerType::Pj,
        'name' => 'Empresa Existente',
        'legal_name' => 'Empresa Existente LTDA',
        'document' => $document,
        'is_client' => true,
    ]);

    $response = $this->post(route('partners.store'), [
        'type' => PartnerType::Pj->value,
        'name' => 'Outra Empresa',
        'legal_name' => 'Outra Empresa LTDA',
        'document' => $document,
        'is_supplier' => true,
    ]);

    $response->assertSessionHasErrors('document');
    expect(Partner::query()->where('document_digits', $document)->count())->toBe(1);
});

test('cadastrar fornecedor com cnpj de cliente existente adiciona papel sem duplicar', function () {
    $document = '66555777000120';

    Partner::query()->where('document_digits', $document)->delete();
    $client = Partner::query()->create([
        'type' => PartnerType::Pj,
        'name' => 'Cliente Existente',
        'legal_name' => 'Cliente Existente LTDA',
        'document' => $document,
        'is_client' => true,
    ]);

    $response = $this->post(route('partners.suppliers.store'), [
        'type' => PartnerType::Pj->value,
        'name' => 'Cliente Existente',
        'legal_name' => 'Cliente Existente LTDA',
        'document' => $document,
    ]);

    $response->assertSessionHasNoErrors();
    $response->assertRedirect(route('partners.suppliers.index'));
    $response->assertSessionHas('success');

    $partner = Partner::query()->find($client->id);

    expect($partner)->not->toBeNull()
        ->and($partner->is_client)->toBeTrue()
        ->and($partner->is_supplier)->toBeTrue()
        ->and(Partner::query()->where('document_digits', $document)->count())->toBe(1);
});

test('lookup por documento retorna parceiro existente', function () {
    Partner::query()->where('document_digits', '39053344705')->delete();
    Partner::query()->create([
        'type' => PartnerType::Pf,
        'name' => 'João Silva Lookup',
        'document' => '39053344705',
        'is_client' => true,
    ]);

    $response = $this->getJson(route('api.lookup.partners.by-document', '39053344705'));

    $response->assertOk()
        ->assertJsonPath('found', true)
        ->assertJsonPath('partner.name', 'João Silva Lookup')
        ->assertJsonPath('partner.document', '390.533.447-05');
});

test('lookup por documento retorna 404 quando não existe', function () {
    $response = $this->getJson(route('api.lookup.partners.by-document', '99999999999'));

    $response->assertNotFound()
        ->assertJsonPath('found', false);
});

test('cadastro por papel preserva roles existentes no upsert por documento', function () {
    $document = '77666777000114';

    Partner::query()->where('document_digits', $document)->delete();
    $partner = Partner::query()->create([
        'type' => PartnerType::Pj,
        'name' => 'Multi Papel',
        'document' => $document,
        'is_client' => true,
    ]);
    $partner->roles()->create(['role_key' => 'client']);

    $response = $this->post(route('partners.suppliers.store'), [
        'type' => PartnerType::Pj->value,
        'name' => 'Multi Papel',
        'document' => $document,
    ]);

    $response->assertSessionHasNoErrors();
    $response->assertRedirect(route('partners.suppliers.index'));

    $fresh = $partner->fresh(['roles']);

    expect($fresh->is_client)->toBeTrue()
        ->and($fresh->is_supplier)->toBeTrue()
        ->and($fresh->roles->pluck('role_key')->all())->toContain('client', 'supplier');
});
