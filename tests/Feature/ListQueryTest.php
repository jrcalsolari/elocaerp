<?php

use App\Enums\PartnerType;
use App\Models\Partner;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Support\Str;

require_once __DIR__.'/../Helpers/TenantHelpers.php';

/**
 * A página veio ordenada pelo nome na direção pedida (mesma comparação binária do SQLite de teste).
 */
function partnerNamesAreSorted(mixed $rows, string $direction): bool
{
    $names = collect($rows)->pluck('name')->values()->all();
    $sorted = $names;
    $direction === 'asc' ? sort($sorted, SORT_STRING) : rsort($sorted, SORT_STRING);

    return count($names) >= 2 && $names === $sorted;
}

beforeEach(function () {
    $this->seed(DatabaseSeeder::class);

    withTenant(function () {
        Partner::query()->where('name', 'like', 'ZZZ %')->forceDelete();
    });
});

test('listagem de parceiros ordena por nome asc via query string', function () {
    actingAsTenantUser();

    $response = $this->get(route('partners.index', [
        'sort' => 'name',
        'direction' => 'asc',
    ]));

    $response->assertOk();
    $response->assertInertia(fn ($page) => $page
        ->component('Partners/Index')
        ->where('filters.sort', 'name')
        ->where('filters.direction', 'asc')
        ->where('filters.page', 1)
        ->where('partners.data', fn ($rows) => partnerNamesAreSorted($rows, 'asc'))
    );
});

test('listagem de parceiros ordena por nome desc via query string', function () {
    actingAsTenantUser();

    $response = $this->get(route('partners.index', [
        'sort' => 'name',
        'direction' => 'desc',
    ]));

    $response->assertOk();
    $response->assertInertia(fn ($page) => $page
        ->where('partners.data', fn ($rows) => partnerNamesAreSorted($rows, 'desc'))
    );
});

test('listagem de parceiros pagina resultados mantendo filtros', function () {
    actingAsTenantUser();

    withTenant(function () {
        for ($i = 1; $i <= 20; $i++) {
            Partner::query()->create([
                'uuid' => (string) Str::uuid(),
                'type' => PartnerType::Pj,
                'name' => sprintf('ZZZ Paginação %02d', $i),
                'status' => 'active',
                'is_client' => true,
            ]);
        }
    });

    $response = $this->get(route('partners.index', [
        'sort' => 'name',
        'direction' => 'asc',
        'page' => 2,
        'search' => 'Paginação',
    ]));

    $response->assertOk();
    $response->assertInertia(fn ($page) => $page
        ->where('filters.sort', 'name')
        ->where('filters.direction', 'asc')
        ->where('filters.page', 2)
        ->where('filters.search', 'Paginação')
        ->where('partners.current_page', 2)
        ->where('partners.per_page', 10)
        ->where('filters.per_page', 10)
        ->has('partners.data', 10)
        ->where('partners.data.0.name', 'ZZZ Paginação 11')
    );
});

test('listagem de parceiros respeita per_page escolhido pelo usuário', function () {
    actingAsTenantUser();

    withTenant(function () {
        for ($i = 1; $i <= 12; $i++) {
            Partner::query()->create([
                'uuid' => (string) Str::uuid(),
                'type' => PartnerType::Pj,
                'name' => sprintf('ZZZ Tamanho %02d', $i),
                'status' => 'active',
                'is_client' => true,
            ]);
        }
    });

    $response = $this->get(route('partners.index', [
        'sort' => 'name',
        'direction' => 'asc',
        'page' => 2,
        'per_page' => 5,
        'search' => 'Tamanho',
    ]));

    $response->assertOk();
    $response->assertInertia(fn ($page) => $page
        ->where('filters.per_page', 5)
        ->where('partners.per_page', 5)
        ->where('partners.current_page', 2)
        ->has('partners.data', 5)
        ->where('partners.data.0.name', 'ZZZ Tamanho 06')
    );
});

test('listagem de produtos expõe filters de ordenação', function () {
    actingAsTenantUser();

    $response = $this->get(route('products.index', [
        'sort' => 'name',
        'direction' => 'desc',
    ]));

    $response->assertOk();
    $response->assertInertia(fn ($page) => $page
        ->component('Products/Index')
        ->where('filters.sort', 'name')
        ->where('filters.direction', 'desc')
        ->has('products.data')
    );
});

test('listagem de depósitos ordena e pagina server-side', function () {
    actingAsTenantUser();

    $response = $this->get(route('settings.warehouses.index', [
        'sort' => 'name',
        'direction' => 'asc',
    ]));

    $response->assertOk();
    $response->assertInertia(fn ($page) => $page
        ->component('Settings/Warehouses/Index')
        ->where('filters.sort', 'name')
        ->where('filters.direction', 'asc')
        ->has('warehouses.data')
        ->has('warehouses.links')
    );
});
