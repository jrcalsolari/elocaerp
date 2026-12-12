<?php

use App\Models\Partner;
use Database\Seeders\DatabaseSeeder;

require_once __DIR__.'/../Helpers/TenantHelpers.php';

beforeEach(function () {
    $this->seed(DatabaseSeeder::class);
});

test('rota de papel de parceiro rejeita múltiplos endereços principais', function () {
    actingAsTenantUser();

    $partner = withTenant(fn () => Partner::query()->where('is_client', true)->first());

    $this->put(route('partners.clients.update', $partner), [
        'name' => $partner->name,
        'legal_name' => $partner->legal_name ?: $partner->name,
        'type' => $partner->type instanceof BackedEnum ? $partner->type->value : $partner->type,
        'document' => $partner->document,
        'addresses' => [
            ['street' => 'Rua A', 'city' => 'São Paulo', 'state' => 'SP', 'is_primary' => true],
            ['street' => 'Rua B', 'city' => 'Rio de Janeiro', 'state' => 'RJ', 'is_primary' => true],
        ],
    ])->assertSessionHasErrors('addresses');
});
