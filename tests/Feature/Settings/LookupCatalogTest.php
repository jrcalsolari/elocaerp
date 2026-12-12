<?php

use App\Models\AddressType;
use App\Models\ContactType;
use App\Models\PartnerClassification;
use App\Models\PartnerOrigin;
use App\Models\SalesChannel;
use Database\Seeders\DatabaseSeeder;

require_once __DIR__.'/../../Helpers/TenantHelpers.php';

beforeEach(function () {
    $this->seed(DatabaseSeeder::class);
    actingAsTenantUser();
});

$catalogs = [
    'origem' => [
        'model' => PartnerOrigin::class,
        'index' => 'settings.partner-origins.index',
        'store' => 'settings.partner-origins.store',
        'update' => 'settings.partner-origins.update',
        'destroy' => 'settings.partner-origins.destroy',
        'title' => 'Origens de parceiro',
        'label' => 'origem',
        'name' => 'QA Origem Overlay',
        'updated' => 'QA Origem Atualizada',
    ],
    'classificação' => [
        'model' => PartnerClassification::class,
        'index' => 'settings.partner-classifications.index',
        'store' => 'settings.partner-classifications.store',
        'update' => 'settings.partner-classifications.update',
        'destroy' => 'settings.partner-classifications.destroy',
        'title' => 'Classificações de parceiro',
        'label' => 'classificação',
        'name' => 'QA Classificação Overlay',
        'updated' => 'QA Classificação Atualizada',
    ],
    'canal' => [
        'model' => SalesChannel::class,
        'index' => 'settings.sales-channels.index',
        'store' => 'settings.sales-channels.store',
        'update' => 'settings.sales-channels.update',
        'destroy' => 'settings.sales-channels.destroy',
        'title' => 'Canais de venda',
        'label' => 'canal de venda',
        'name' => 'QA Canal Overlay',
        'updated' => 'QA Canal Atualizado',
    ],
    'contato' => [
        'model' => ContactType::class,
        'index' => 'settings.contact-types.index',
        'store' => 'settings.contact-types.store',
        'update' => 'settings.contact-types.update',
        'destroy' => 'settings.contact-types.destroy',
        'title' => 'Tipos de contato',
        'label' => 'tipo de contato',
        'name' => 'QA Contato Overlay',
        'updated' => 'QA Contato Atualizado',
    ],
    'endereço' => [
        'model' => AddressType::class,
        'index' => 'settings.address-types.index',
        'store' => 'settings.address-types.store',
        'update' => 'settings.address-types.update',
        'destroy' => 'settings.address-types.destroy',
        'title' => 'Tipos de endereço',
        'label' => 'tipo de endereço',
        'name' => 'QA Endereço Overlay',
        'updated' => 'QA Endereço Atualizado',
    ],
];

foreach ($catalogs as $key => $catalog) {
    test("listagem de {$key} usa overlay Lookup e título amigável", function () use ($catalog) {
        $this->get(route($catalog['index']))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('Settings/Lookup/Index')
                ->where('title', $catalog['title'])
                ->where('entityLabel', $catalog['label'])
                ->has('items.data')
                ->has('routes.store')
                ->has('fields')
                ->where('modalProps', null)
            );

        $this->get(route($catalog['index'], ['_modal' => 'create']))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('modalProps.record', null)
                ->where('modalProps.routes.store', $catalog['store'])
                ->where('modalProps.routes.update', $catalog['update'])
            );
    });

    test("create de {$key} persiste e busca vazia não lista o registro", function () use ($catalog) {
        $this->post(route($catalog['store']), [
            'name' => $catalog['name'],
            'active' => true,
        ])->assertRedirect();

        $record = $catalog['model']::query()->where('name', $catalog['name'])->first();

        expect($record)->not->toBeNull();

        $this->get(route($catalog['index'], ['search' => 'ZZZ-QA-EMPTY-LOOKUP']))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('Settings/Lookup/Index')
                ->has('items.data', 0)
            );
    });

    test("overlay edit de {$key} devolve o registro certo com rotas", function () use ($catalog) {
        $record = $catalog['model']::query()->create([
            'name' => $catalog['name'].' Edit',
            'active' => true,
        ]);

        $this->get(route($catalog['index'], [
            '_modal' => 'edit',
            '_record' => $record->id,
        ]))->assertOk()->assertInertia(fn ($page) => $page
            ->component('Settings/Lookup/Index')
            ->where('modalProps.record.id', $record->id)
            ->where('modalProps.record.name', $record->name)
            ->where('modalProps.routes.update', $catalog['update'])
            ->where('modalProps.routes.store', $catalog['store'])
        );
    });

    test("update e destroy de {$key} funcionam no overlay", function () use ($catalog) {
        $record = $catalog['model']::query()->create([
            'name' => $catalog['name'].' Destroy',
            'active' => true,
        ]);

        $this->put(route($catalog['update'], $record), [
            'name' => $catalog['updated'],
            'active' => true,
        ])->assertRedirect();

        expect($record->fresh()->name)->toBe($catalog['updated']);

        $this->delete(route($catalog['destroy'], $record))->assertRedirect();

        expect($catalog['model']::query()->find($record->id))->toBeNull();
    });
}
