<?php

use App\Enums\PartnerType;
use App\Models\Partner;

test('modal de edição carrega via POST workspace sem depender de query string na URL', function () {
    actingAsTenantUser();

    $partner = withTenant(function () {
        return Partner::query()->create([
            'type' => PartnerType::Pf,
            'name' => 'Cliente Workspace Modal',
            'legal_name' => 'Cliente Workspace Modal',
            'document' => '52998224725',
            'is_client' => true,
        ]);
    });

    $this->post(route('partners.clients.workspace'), [
        '_modal' => 'edit',
        '_record' => $partner->id,
    ])
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Partners/RoleIndex')
            ->has('modalProps.partner')
            ->where('modalProps.partner.id', $partner->id));
});
