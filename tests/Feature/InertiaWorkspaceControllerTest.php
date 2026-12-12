<?php

use App\Enums\CommercialDocumentType;
use App\Enums\PartnerType;
use App\Http\Middleware\HandleInertiaRequests;
use App\Models\Branch;
use App\Models\CommercialDocument;
use App\Models\Partner;
use App\Models\Warehouse;

test('inertia workspace encaminha modal de parceiro sem query string na rota alvo', function () {
    actingAsTenantUser();

    $partner = withTenant(function () {
        return Partner::query()->create([
            'type' => PartnerType::Pf,
            'name' => 'Cliente Gateway Workspace',
            'legal_name' => 'Cliente Gateway Workspace',
            'document' => '39053344705',
            'is_client' => true,
        ]);
    });

    $this->post(route('inertia.workspace'), [
        '_target_route' => 'partners.clients.index',
        '_modal' => 'edit',
        '_record' => $partner->id,
    ])
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Partners/RoleIndex')
            ->has('modalProps.partner')
            ->where('modalProps.partner.id', $partner->id));
});

test('inertia workspace rejeita rota alvo que não é listagem', function () {
    actingAsTenantUser();

    $this->post(route('inertia.workspace'), [
        '_target_route' => 'partners.clients.store',
        '_modal' => 'edit',
    ])->assertStatus(422);
});

test('inertia workspace recarrega o DRE com o mês escolhido', function () {
    actingAsTenantUser();

    $this->post(route('inertia.workspace'), [
        '_target_route' => 'financial.reports.dre',
        'month' => '2026-11',
        'compare' => 'previous_month',
    ])
        ->assertOk()
        ->assertInertia(fn ($page) => $page->component('Financial/Dre/Index'));
});

test('editar locação de outra filial inclui o depósito dela nas opções', function () {
    actingAsTenantUser();

    [$rental, $warehouse, $mainWarehouse] = withTenant(function () {
        $main = Branch::query()->where('is_main', true)->first()
            ?? Branch::query()->create([
                'name' => 'Filial principal teste',
                'is_main' => true,
                'active' => true,
            ]);

        $branch = Branch::query()->create([
            'name' => 'Filial locação workspace',
            'is_main' => false,
            'active' => true,
        ]);

        $mainWarehouse = Warehouse::query()->create([
            'branch_id' => $main->id,
            'name' => 'Depósito principal teste',
            'code' => 'DEP-WS-MAIN',
            'active' => true,
        ]);

        $warehouse = Warehouse::query()->create([
            'branch_id' => $branch->id,
            'name' => 'Depósito da locação',
            'code' => 'DEP-WS-LOC',
            'active' => true,
        ]);

        $rental = CommercialDocument::query()->create([
            'type' => CommercialDocumentType::Rental,
            'status' => 'draft',
            'number' => 'LOC-WS-'.uniqid(),
            'branch_id' => $branch->id,
            'warehouse_id' => $warehouse->id,
            'start_date' => now()->toDateString(),
            'end_date' => now()->addDays(3)->toDateString(),
            'subtotal' => 0,
            'total' => 0,
        ]);

        return [$rental, $warehouse, $mainWarehouse];
    });

    $this->post(route('inertia.workspace'), [
        '_target_route' => 'commercial.rentals.index',
        '_modal' => 'edit-rental',
        '_record' => $rental->id,
    ])
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Commercial/Rentals/Index')
            ->where('modalProps.record.id', $rental->id)
            ->where('modalProps.record.number', $rental->number)
            ->where('modalProps.sequencePreview', '')
            ->where('modalProps.warehouses', function ($warehouses) use ($warehouse, $mainWarehouse) {
                $ids = collect($warehouses)->pluck('id');

                return $ids->contains($warehouse->id) && $ids->contains($mainWarehouse->id);
            }));
});

test('partial do workspace mantém a sessão no pedido seguinte', function () {
    config([
        'session.driver' => 'database',
        'session.connection' => 'central',
    ]);
    app()->forgetInstance('session');
    app()->forgetInstance('session.store');
    app('auth')->forgetGuards();

    $login = $this->withHeaders(['HOST' => 'demo.localhost'])->post('/login', [
        'email' => 'admin@gestaohub.test',
        'password' => 'password',
    ]);

    $login->assertRedirect();

    $sessionCookie = collect($login->headers->getCookies())
        ->first(fn ($cookie) => $cookie->getName() === config('session.cookie'));

    expect($sessionCookie)->not->toBeNull();

    $cookie = fn () => $this->withHeaders(['HOST' => 'demo.localhost'])
        ->withUnencryptedCookie($sessionCookie->getName(), $sessionCookie->getValue());

    app('auth')->forgetGuards();

    $index = $cookie()->get(route('commercial.rentals.index'));

    $index->assertOk()
        ->assertInertia(fn ($page) => $page->component('Commercial/Rentals/Index'));

    app('auth')->forgetGuards();

    $workspace = $cookie()->post(route('inertia.workspace'), [
        '_target_route' => 'commercial.rentals.index',
        'search' => 'LOC-9',
    ]);

    $workspace->assertOk()
        ->assertInertia(fn ($page) => $page->component('Commercial/Rentals/Index'));

    $nextCookie = collect($workspace->headers->getCookies())
        ->first(fn ($cookie) => $cookie->getName() === config('session.cookie'))
        ?? $sessionCookie;

    app('auth')->forgetGuards();

    $this->withHeaders(['HOST' => 'demo.localhost'])
        ->withUnencryptedCookie($nextCookie->getName(), $nextCookie->getValue())
        ->get(route('commercial.rentals.index'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Commercial/Rentals/Index')
            ->where('auth.user.email', 'admin@gestaohub.test'));
});

test('toda resposta Inertia informa a rota que a gerou, inclusive no workspace e em recarga parcial', function () {
    actingAsTenantUser();

    $this->get(route('construtor.index'))
        ->assertInertia(fn ($page) => $page->where('responseRoute', 'construtor.index'));

    $this->post(route('inertia.workspace'), ['_target_route' => 'construtor.index'])
        ->assertInertia(fn ($page) => $page->where('responseRoute', 'construtor.index'));

    $version = app(HandleInertiaRequests::class)->version(request());

    $this->withHeaders([
        'X-Inertia' => 'true',
        'X-Inertia-Version' => (string) $version,
        'X-Inertia-Partial-Component' => 'Cockpit/Index',
        'X-Inertia-Partial-Data' => 'tabPayload',
    ])->get(route('cockpit.tabs.show', 'geral'))
        ->assertOk()
        ->assertJsonPath('props.responseRoute', 'cockpit.tabs.show');
});
