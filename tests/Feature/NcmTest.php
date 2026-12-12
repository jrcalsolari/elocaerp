<?php

use App\Enums\ControlMode;
use App\Events\Realtime\NcmCatalogSynced;
use App\Jobs\Fiscal\SyncNcmsJob;
use App\Models\Ncm;
use App\Models\Product;
use App\Services\Integrations\BrasilApiNcmService;
use App\Support\Cache\IntegrationCache;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Bus\UniqueLock;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;

require_once __DIR__.'/../Helpers/TenantHelpers.php';

beforeEach(function () {
    $this->seed(DatabaseSeeder::class);
    IntegrationCache::repository()->clear();
});

test('consulta de NCM funciona com tenancy e cache', function () {
    actingAsTenantUser();

    Http::fake([
        'brasilapi.com.br/api/ncm/v1/33051000' => Http::response([
            'codigo' => '3305.10.00',
            'descricao' => '- Xampus',
            'data_inicio' => '2022-04-01',
            'data_fim' => '9999-12-31',
            'tipo_ato' => 'Res Camex',
            'numero_ato' => '000272',
            'ano_ato' => '2021',
        ]),
    ]);

    $this->getJson(route('api.lookup.ncm', '33051000'))
        ->assertOk()
        ->assertJsonPath('code', '33051000')
        ->assertJsonPath('description', '- Xampus');
});

test('consulta de NCM remove tags HTML da descrição da BrasilAPI', function () {
    actingAsTenantUser();

    Http::fake([
        'brasilapi.com.br/api/ncm/v1/03019900' => Http::response([
            'codigo' => '0301.99.00',
            'descricao' => 'Tilápias (<i>Tilapia</i> spp.<i>, Oreochromis</i> spp.<i>, Sarotherodon</i> spp.<i>, Danakilia</i> spp.; seus híbridos)',
        ]),
    ]);

    $this->getJson(route('api.lookup.ncm', '03019900'))
        ->assertOk()
        ->assertJsonPath(
            'description',
            'Tilápias (Tilapia spp., Oreochromis spp., Sarotherodon spp., Danakilia spp.; seus híbridos)',
        );
});

test('consulta de NCM retorna 404 quando código não existe', function () {
    actingAsTenantUser();

    Http::fake([
        'brasilapi.com.br/api/ncm/v1/99999999' => Http::response([], 404),
    ]);

    $this->getJson(route('api.lookup.ncm', '99999999'))
        ->assertNotFound();
});

test('usuário autenticado pode listar NCMs', function () {
    actingAsTenantUser();

    withTenant(fn () => Ncm::query()->create([
        'code' => '33051000',
        'description' => 'Xampus',
    ]));

    $this->get(route('fiscal.ncms.index'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Fiscal/Ncms/Index')
            ->has('ncms.data', 1)
        );
});

test('usuário autenticado pode cadastrar NCM', function () {
    actingAsTenantUser();

    $this->post(route('fiscal.ncms.store'), [
        'code' => '33051000',
        'description' => 'Xampus',
    ])->assertRedirect();

    withTenant(function () {
        $ncm = Ncm::query()->where('code', '33051000')->first();
        expect($ncm)->not->toBeNull();
        expect($ncm->description)->toBe('Xampus');
    });
});

test('sincronização de NCMs reutiliza cache da listagem completa por 24 horas', function () {
    actingAsTenantUser();

    Http::fake([
        'brasilapi.com.br/api/ncm/v1' => Http::response([
            [
                'codigo' => '3305.10.00',
                'descricao' => 'Xampus',
                'data_inicio' => '2022-04-01',
                'data_fim' => '9999-12-31',
            ],
        ]),
    ]);

    $this->post(route('fiscal.ncms.sync'))->assertRedirect();
    $this->post(route('fiscal.ncms.sync'))->assertRedirect();

    expect(collect(Http::recorded())->filter(
        fn ($pair) => str_contains($pair[0]->url(), 'brasilapi.com.br/api/ncm/v1'),
    ))->toHaveCount(1);
});

test('sincronização de NCMs cria atualiza restaura e remove ausentes', function () {
    actingAsTenantUser();

    withTenant(function () {
        Ncm::query()->create([
            'code' => '11111111',
            'description' => 'Será removido',
        ]);

        $trashed = Ncm::query()->create([
            'code' => '22222222',
            'description' => 'Será restaurado',
        ]);
        $trashed->delete();

        Ncm::query()->create([
            'code' => '33051000',
            'description' => 'Descrição antiga',
        ]);
    });

    Http::fake([
        'brasilapi.com.br/api/ncm/v1' => Http::response([
            [
                'codigo' => '3305.10.00',
                'descricao' => 'Xampus atualizado',
                'data_inicio' => '2022-04-01',
                'data_fim' => '9999-12-31',
            ],
            [
                'codigo' => '2222.22.22',
                'descricao' => 'Restaurado via sync',
                'data_inicio' => '2022-04-01',
                'data_fim' => '9999-12-31',
            ],
        ]),
    ]);

    $this->post(route('fiscal.ncms.sync'))
        ->assertRedirect()
        ->assertSessionHas('success', 'Sincronização de NCMs iniciada. A lista atualiza quando terminar.');

    withTenant(function () {
        expect(Ncm::query()->where('code', '11111111')->exists())->toBeFalse();
        expect(Ncm::withTrashed()->where('code', '11111111')->exists())->toBeTrue();

        $restored = Ncm::query()->where('code', '22222222')->first();
        expect($restored)->not->toBeNull();
        expect($restored->description)->toBe('Restaurado via sync');

        $updated = Ncm::query()->where('code', '33051000')->first();
        expect($updated)->not->toBeNull();
        expect($updated->description)->toBe('Xampus atualizado');
    });
});

test('sincronização de NCMs enfileira o job sem gravar na requisição', function () {
    actingAsTenantUser();
    Queue::fake();

    Http::fake([
        'brasilapi.com.br/api/ncm/v1' => Http::response([
            [
                'codigo' => '3305.10.00',
                'descricao' => 'Xampus',
            ],
        ]),
    ]);

    $this->post(route('fiscal.ncms.sync'))
        ->assertRedirect()
        ->assertSessionHas('success', 'Sincronização de NCMs iniciada. A lista atualiza quando terminar.');

    $this->post(route('fiscal.ncms.sync'))
        ->assertRedirect()
        ->assertSessionHas('error', 'Já existe uma sincronização de NCMs em andamento.');

    Queue::assertPushed(SyncNcmsJob::class, 1);
    Queue::assertPushed(SyncNcmsJob::class, function (SyncNcmsJob $job) {
        return $job->tenantId === 'demo';
    });

    $lockKey = config('cache.prefix').UniqueLock::getKey(new SyncNcmsJob('demo'));

    expect(DB::connection('central')->table('cache_locks')->where('key', $lockKey)->exists())->toBeTrue();

    withTenant(fn () => expect(Ncm::query()->where('code', '33051000')->exists())->toBeFalse());
    Http::assertNotSent(fn ($request) => str_contains($request->url(), 'brasilapi.com.br'));
});

test('listagem de NCM segue quando o cache da BrasilAPI não pode ser gravado', function () {
    actingAsTenantUser();

    config([
        'cache.stores.integrations' => [
            'driver' => 'file',
            'path' => '/proc/ncm-cache-unwritable',
            'lock_path' => '/proc/ncm-cache-unwritable',
        ],
    ]);
    app('cache')->forgetDriver('integrations');

    Http::fake([
        'brasilapi.com.br/api/ncm/v1' => Http::response([
            [
                'codigo' => '3305.10.00',
                'descricao' => 'Xampus',
            ],
        ]),
    ]);

    $items = app(BrasilApiNcmService::class)->listAll();

    expect($items)->toHaveCount(1)
        ->and($items[0]['code'])->toBe('33051000');
});

test('job de sincronização grava o catálogo e avisa o frontend', function () {
    actingAsTenantUser();
    Event::fake([NcmCatalogSynced::class]);

    Http::fake([
        'brasilapi.com.br/api/ncm/v1' => Http::response([
            [
                'codigo' => '3305.10.00',
                'descricao' => 'Xampus',
                'data_inicio' => '2022-04-01',
                'data_fim' => '9999-12-31',
            ],
        ]),
    ]);

    app()->call([new SyncNcmsJob('demo'), 'handle']);

    withTenant(function () {
        $ncm = Ncm::query()->where('code', '33051000')->first();
        expect($ncm)->not->toBeNull();
        expect($ncm->description)->toBe('Xampus');
    });

    Event::assertDispatched(NcmCatalogSynced::class, function (NcmCatalogSynced $event) {
        return $event->tenantId === 'demo'
            && $event->status === 'completed'
            && $event->stats['created'] === 1
            && $event->broadcastAs() === 'ncm.catalog.synced'
            && $event->broadcastOn()[0]->name === 'private-tenant.demo.fiscal.ncms';
    });
});

test('produto pode ser salvo com ncm_id', function () {
    actingAsTenantUser();

    $ncmId = withTenant(fn () => Ncm::query()->create([
        'code' => '33051000',
        'description' => 'Xampus',
    ])->id);

    $this->post(route('products.store'), [
        'name' => 'Produto com NCM',
        'control_mode' => ControlMode::QuantityTracked->value,
        'ncm_id' => $ncmId,
        'sale_enabled' => false,
    ])->assertRedirect();

    withTenant(function () use ($ncmId) {
        $product = Product::query()->where('name', 'Produto com NCM')->first();
        expect($product)->not->toBeNull();
        expect($product->ncm_id)->toBe($ncmId);
    });
});

test('NCM vinculado a produto não pode ser excluído manualmente', function () {
    actingAsTenantUser();

    $ncm = withTenant(function () {
        $ncm = Ncm::query()->create([
            'code' => '33051000',
            'description' => 'Xampus',
        ]);

        Product::query()->create([
            'name' => 'Produto vinculado',
            'control_mode' => ControlMode::QuantityTracked->value,
            'ncm_id' => $ncm->id,
        ]);

        return $ncm;
    });

    $this->delete(route('fiscal.ncms.destroy', $ncm))
        ->assertRedirect()
        ->assertSessionHasErrors('delete');

    withTenant(fn () => expect(Ncm::query()->find($ncm->id))->not->toBeNull());
});
