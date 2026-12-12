<?php

use App\Models\Partner;
use App\Models\PartnerAddress;
use App\Models\PartnerLocationSector;
use Database\Seeders\DatabaseSeeder;

require_once __DIR__.'/../../Helpers/TenantHelpers.php';

beforeEach(function () {
    $this->seed(DatabaseSeeder::class);
});

test('usuário autorizado cadastra setor em endereço do parceiro', function () {
    actingAsTenantUser();

    $address = withTenant(function () {
        $partner = Partner::query()->where('is_client', true)->first();

        return PartnerAddress::query()->create([
            'partner_id' => $partner->id,
            'type' => 'primary',
            'street' => 'Rua Field Test',
            'city' => 'São Paulo',
            'state' => 'SP',
        ]);
    });

    $response = $this->post(route('field.partner-addresses.sectors.store', $address), [
        'name' => 'Setor A',
    ]);

    $response->assertRedirect();

    withTenant(function () use ($address) {
        expect(PartnerLocationSector::query()->where('partner_address_id', $address->id)->count())->toBe(1);
    });
});
