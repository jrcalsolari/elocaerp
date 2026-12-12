<?php

declare(strict_types=1);

use App\Enums\ControlMode;
use App\Enums\InboundWebhookDeliveryStatus;
use App\Models\CommercialDocument;
use App\Models\InboundWebhook;
use App\Models\InboundWebhookDelivery;
use App\Models\InboundWebhookRecordLink;
use App\Models\Partner;
use App\Models\Product;
use App\Models\Warehouse;
use App\Services\Integrations\Inbound\InboundDeliveryRunner;
use App\Services\Integrations\Inbound\InboundWebhookService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Support\Str;

require_once __DIR__.'/../../Helpers/TenantHelpers.php';

beforeEach(function () {
    $this->seed(DatabaseSeeder::class);
    $this->user = actingAsTenantUser();
});

/**
 * @param  array<string, mixed>  $attributes
 */
function inboundWebhookFor(array $attributes): InboundWebhook
{
    return app(InboundWebhookService::class)->create(array_merge([
        'name' => 'Integração teste',
        'source_system' => 'loja',
        'operation_mode' => 'upsert',
        'external_id_path' => '$.id',
    ], $attributes), test()->user->id)['webhook'];
}

/**
 * @param  array<mixed>  $payload
 */
function runInbound(InboundWebhook $webhook, array $payload): InboundWebhookDelivery
{
    $delivery = InboundWebhookDelivery::query()->create([
        'inbound_webhook_id' => $webhook->id,
        'idempotency_key' => 'test:'.Str::uuid(),
        'payload' => $payload,
        'signature_valid' => true,
        'status' => InboundWebhookDeliveryStatus::Received,
    ]);

    app(InboundDeliveryRunner::class)->run($delivery);

    return $delivery->fresh();
}

function clientMapping(): array
{
    return ['fields' => [
        ['target' => 'name', 'source' => '$.customer.name', 'transforms' => [['fn' => 'trim']]],
        ['target' => 'document', 'source' => '$.customer.cpf', 'transforms' => [['fn' => 'digits_only']]],
        ['target' => 'email', 'source' => '$.customer.email', 'transforms' => [['fn' => 'lower']]],
    ], 'children' => []];
}

test('cria cliente com flag de cliente e guarda o vínculo do ID externo', function () {
    $webhook = inboundWebhookFor(['target_key' => 'client', 'mapping' => clientMapping()]);

    $delivery = runInbound($webhook, ['id' => 'cus_1', 'customer' => ['name' => '  Ana Souza ', 'cpf' => '384.917.265-19', 'email' => 'ANA@EXEMPLO.COM']]);

    expect($delivery->status)->toBe(InboundWebhookDeliveryStatus::Succeeded, (string) $delivery->error_message.json_encode($delivery->errors));

    $partner = Partner::query()->where('name', 'Ana Souza')->sole();
    expect($partner->name)->toBe('Ana Souza')
        ->and($partner->email)->toBe('ana@exemplo.com')
        ->and((bool) $partner->is_client)->toBeTrue()
        ->and($delivery->result['records'][0]['action'])->toBe('created');

    expect(InboundWebhookRecordLink::query()
        ->where(['source_system' => 'loja', 'entity_key' => 'client', 'external_id' => 'cus_1'])
        ->value('internal_id'))->toBe($partner->id);
});

test('segundo evento com o mesmo ID externo atualiza o registro em vez de criar outro', function () {
    $webhook = inboundWebhookFor(['target_key' => 'client', 'mapping' => clientMapping()]);

    runInbound($webhook, ['id' => 'cus_2', 'customer' => ['name' => 'Bruno', 'cpf' => '627.153.948-37', 'email' => 'b@x.com']]);
    $delivery = runInbound($webhook, ['id' => 'cus_2', 'customer' => ['name' => 'Bruno Lima', 'cpf' => '627.153.948-37', 'email' => 'bruno@x.com']]);

    expect($delivery->status)->toBe(InboundWebhookDeliveryStatus::Succeeded, (string) $delivery->error_message.json_encode($delivery->errors))
        ->and($delivery->result['records'][0]['action'])->toBe('updated');

    $partners = Partner::query()->where('email', 'bruno@x.com')->orWhere('email', 'b@x.com')->get();
    expect($partners)->toHaveCount(1)
        ->and($partners->first()->name)->toBe('Bruno Lima')
        ->and($partners->first()->email)->toBe('bruno@x.com');
});

test('modo só atualizar ignora ID externo ainda não recebido', function () {
    $webhook = inboundWebhookFor(['target_key' => 'client', 'operation_mode' => 'update_only', 'mapping' => clientMapping()]);

    $delivery = runInbound($webhook, ['id' => 'cus_new', 'customer' => ['name' => 'Carla', 'cpf' => '', 'email' => 'c@x.com']]);

    expect($delivery->status)->toBe(InboundWebhookDeliveryStatus::Filtered)
        ->and(Partner::query()->where('email', 'c@x.com')->exists())->toBeFalse();
});

test('filtro ignora eventos que não atendem à regra', function () {
    $webhook = inboundWebhookFor([
        'target_key' => 'client',
        'mapping' => clientMapping(),
        'filter_rules' => [['path' => '$.event', 'operator' => 'equals', 'value' => 'customer.created']],
    ]);

    $delivery = runInbound($webhook, ['event' => 'customer.deleted', 'id' => 'cus_3', 'customer' => ['name' => 'Davi']]);

    expect($delivery->status)->toBe(InboundWebhookDeliveryStatus::Filtered)
        ->and(Partner::query()->where('name', 'Davi')->exists())->toBeFalse();
});

test('cria venda com itens resolvendo cliente pelo CPF e produto pelo SKU', function () {
    ['client' => $client, 'product' => $product] = [
        'client' => Partner::query()->create(['type' => 'pf', 'name' => 'Cliente Loja', 'document' => '52998224725', 'is_client' => true, 'status' => 'active']),
        'product' => Product::query()->create([
            'sku' => 'SKU-INB-1',
            'name' => 'Camiseta',
            'control_mode' => ControlMode::QuantityUntracked,
            'tracks_stock' => false,
            'sale_enabled' => true,
            'status' => 'active',
        ]),
    ];

    $webhook = inboundWebhookFor(['target_key' => 'sale', 'mapping' => [
        'fields' => [
            ['target' => 'partner_id', 'source' => '$.customer.cpf', 'transforms' => [['fn' => 'lookup', 'table' => 'partners', 'column' => 'document', 'digits' => true]]],
            ['target' => 'notes', 'transforms' => [['fn' => 'template', 'template' => 'Pedido {$.id} da loja']]],
        ],
        'children' => [[
            'child' => 'items',
            'source' => '$.items[*]',
            'fields' => [
                ['target' => 'product_id', 'source' => '$.sku', 'transforms' => [['fn' => 'lookup', 'table' => 'products', 'column' => 'sku']]],
                ['target' => 'quantity', 'source' => '$.qty', 'transforms' => [['fn' => 'number']]],
                ['target' => 'unit_price', 'source' => '$.price_cents', 'transforms' => [['fn' => 'cents_to_decimal']]],
            ],
        ]],
    ]]);

    $delivery = runInbound($webhook, [
        'id' => 'ord_10',
        'customer' => ['cpf' => '529.982.247-25'],
        'items' => [
            ['sku' => 'SKU-INB-1', 'qty' => '2', 'price_cents' => 4990],
            ['sku' => 'SKU-INB-1', 'qty' => '1', 'price_cents' => 1000],
        ],
    ]);

    expect($delivery->status)->toBe(InboundWebhookDeliveryStatus::Succeeded);

    $sale = CommercialDocument::query()->findOrFail($delivery->result['records'][0]['internal_id']);
    expect($sale->notes)->toBe('Pedido ord_10 da loja')
        ->and((float) $sale->total)->toBe(109.8)
        ->and($sale->items)->toHaveCount(2)
        ->and($sale->items->pluck('product_id')->unique()->all())->toBe([$product->id])
        ->and($sale->parties()->where('role', 'customer')->value('partner_id'))->toBe($client->id);
});

test('venda que saiu do rascunho bloqueia a atualização e mantém os dados', function () {
    $product = Product::query()->create([
        'sku' => 'SKU-INB-2',
        'name' => 'Boné',
        'control_mode' => ControlMode::QuantityUntracked,
        'tracks_stock' => false,
        'sale_enabled' => true,
        'status' => 'active',
    ]);
    $client = Partner::query()->create(['type' => 'pf', 'name' => 'Cliente Bloqueio', 'is_client' => true, 'status' => 'active']);

    $webhook = inboundWebhookFor(['target_key' => 'sale', 'mapping' => [
        'fields' => [['target' => 'partner_id', 'fixed' => $client->id], ['target' => 'notes', 'source' => '$.note']],
        'children' => [[
            'child' => 'items',
            'source' => '$.items',
            'fields' => [
                ['target' => 'product_id', 'fixed' => $product->id],
                ['target' => 'quantity', 'source' => '$.qty'],
            ],
        ]],
    ]]);

    $created = runInbound($webhook, ['id' => 'ord_20', 'note' => 'original', 'items' => [['qty' => 1]]]);
    $sale = CommercialDocument::query()->findOrFail($created->result['records'][0]['internal_id']);
    $sale->forceFill(['status' => 'approved'])->save();

    $blocked = runInbound($webhook, ['id' => 'ord_20', 'note' => 'alterada', 'items' => [['qty' => 3]]]);

    expect($blocked->status)->toBe(InboundWebhookDeliveryStatus::Locked)
        ->and($blocked->error_message)->not->toBeEmpty()
        ->and($sale->fresh()->notes)->toBe('original');
});

test('erro de conversão de campo falha sem gravar e aponta o campo', function () {
    $webhook = inboundWebhookFor(['target_key' => 'financial_title_receivable', 'mapping' => ['fields' => [
        ['target' => 'description', 'source' => '$.description'],
        ['target' => 'amount', 'source' => '$.amount', 'transforms' => [['fn' => 'number']]],
        ['target' => 'due_date', 'source' => '$.due', 'transforms' => [['fn' => 'date', 'format' => 'd/m/Y']]],
    ], 'children' => []]]);

    $delivery = runInbound($webhook, ['id' => 'inv_1', 'description' => 'Mensalidade', 'amount' => '150,00', 'due' => '2026-13-45']);

    expect($delivery->status)->toBe(InboundWebhookDeliveryStatus::Failed)
        ->and($delivery->errors)->toHaveKey('due_date')
        ->and(InboundWebhookRecordLink::query()->where('external_id', 'inv_1')->exists())->toBeFalse();
});

test('simulação valida e mostra o que seria criado sem gravar', function () {
    $webhook = inboundWebhookFor(['target_key' => 'client', 'mapping' => clientMapping()]);

    $result = app(InboundWebhookService::class)->test($webhook, ['id' => 'cus_dry', 'customer' => ['name' => 'Elisa Dry', 'cpf' => '', 'email' => 'elisa@x.com']]);

    expect($result['status'])->toBe('succeeded')
        ->and($result['preview']['action'])->toBe('create')
        ->and($result['preview']['data']['name'])->toBe('Elisa Dry')
        ->and(Partner::query()->where('email', 'elisa@x.com')->exists())->toBeFalse()
        ->and($webhook->fresh()->sample_payload['id'])->toBe('cus_dry');
});

test('reprocessar cria um novo evento ligado ao original', function () {
    $webhook = inboundWebhookFor(['target_key' => 'client', 'mapping' => clientMapping()]);
    $original = runInbound($webhook, ['id' => 'cus_r', 'customer' => ['name' => '', 'cpf' => '', 'email' => '']]);
    expect($original->status)->toBe(InboundWebhookDeliveryStatus::Failed);

    $this->post(route('platform.inbound-webhooks.deliveries.reprocess', $original))->assertRedirect();

    $replay = InboundWebhookDelivery::query()->where('replay_of_id', $original->id)->sole();
    expect($replay->payload)->toBe($original->payload);
});

function nameEmailMapping(string $namePath = '$.customer.name'): array
{
    return ['fields' => [
        ['target' => 'name', 'source' => $namePath],
        ['target' => 'email', 'source' => '$.customer.email'],
    ], 'children' => []];
}

function saleProduct(string $sku): Product
{
    return Product::query()->create([
        'sku' => $sku,
        'name' => 'Produto '.$sku,
        'control_mode' => ControlMode::QuantityUntracked,
        'tracks_stock' => false,
        'sale_enabled' => true,
        'status' => 'active',
    ]);
}

/**
 * Venda cujo cliente vem do registro criado pela ação anterior ($actions.<chave>.id).
 */
function saleFromPreviousAction(string $actionKey): array
{
    return [
        'fields' => [
            ['target' => 'partner_id', 'source' => '$actions.'.$actionKey.'.id'],
        ],
        'children' => [[
            'child' => 'items',
            'source' => '$.items[*]',
            'fields' => [
                ['target' => 'product_id', 'source' => '$.sku', 'transforms' => [['fn' => 'lookup', 'table' => 'products', 'column' => 'sku']]],
                ['target' => 'quantity', 'source' => '$.qty', 'transforms' => [['fn' => 'number']]],
                ['target' => 'unit_price', 'source' => '$.price', 'transforms' => [['fn' => 'number']]],
            ],
        ]],
    ];
}

test('ação condicional com "parar aqui" funciona como switch pelo valor do evento', function () {
    $webhook = inboundWebhookFor([
        'target_key' => 'client',
        'principal_mode' => 'never',
        'routes' => [
            ['name' => 'Cliente', 'stop_after' => true, 'target_key' => 'client', 'mapping' => nameEmailMapping(),
                'conditions' => ['match' => 'all', 'rules' => [['path' => '$.event_name', 'operator' => 'equals', 'value' => 'customer.created']]]],
            ['name' => 'Fornecedor', 'target_key' => 'supplier', 'mapping' => nameEmailMapping(),
                'conditions' => ['match' => 'any', 'rules' => [
                    ['path' => '$.event_name', 'operator' => 'equals', 'value' => 'supplier.created'],
                    ['path' => '$.event_name', 'operator' => 'equals', 'value' => 'customer.created'],
                ]]],
        ],
    ]);

    $asClient = runInbound($webhook, ['event_name' => 'customer.created', 'id' => 'p1', 'customer' => ['name' => 'Elisa Cliente', 'email' => 'elisa@x.com']]);
    $asSupplier = runInbound($webhook, ['event_name' => 'supplier.created', 'id' => 'p2', 'customer' => ['name' => 'Fábrica Fornecedora', 'email' => 'fab@x.com']]);
    $ignored = runInbound($webhook, ['event_name' => 'order.paid', 'id' => 'p3', 'customer' => ['name' => 'Ninguém', 'email' => 'n@x.com']]);

    expect($asClient->status)->toBe(InboundWebhookDeliveryStatus::Succeeded, (string) $asClient->error_message)
        ->and(array_column($asClient->actions_run, 'key'))->toBe(['cliente'])
        ->and((bool) Partner::query()->where('name', 'Elisa Cliente')->sole()->is_client)->toBeTrue()
        ->and($asSupplier->status)->toBe(InboundWebhookDeliveryStatus::Succeeded, (string) $asSupplier->error_message)
        ->and((bool) Partner::query()->where('name', 'Fábrica Fornecedora')->sole()->is_supplier)->toBeTrue()
        ->and($ignored->status)->toBe(InboundWebhookDeliveryStatus::Filtered)
        ->and(Partner::query()->where('name', 'Ninguém')->exists())->toBeFalse();
});

test('um evento alimenta várias entidades e a ação seguinte usa o registro criado pela anterior', function () {
    $product = saleProduct('SKU-ACT-1');
    $webhook = inboundWebhookFor([
        'target_key' => 'client',
        'mapping' => nameEmailMapping(),
        'routes' => [[
            'name' => 'Venda', 'target_key' => 'sale', 'mapping' => saleFromPreviousAction('principal'),
            'conditions' => ['rules' => [['path' => '$.items', 'operator' => 'exists']]],
        ]],
    ]);

    $delivery = runInbound($webhook, [
        'id' => 'ord_50',
        'customer' => ['name' => 'Gustavo Comprador', 'email' => 'gus@x.com'],
        'items' => [['sku' => 'SKU-ACT-1', 'qty' => 3, 'price' => 10]],
    ]);

    expect($delivery->status)->toBe(InboundWebhookDeliveryStatus::Succeeded, (string) $delivery->error_message.json_encode($delivery->errors))
        ->and(array_column($delivery->result['records'], 'target_key'))->toBe(['client', 'sale']);

    $client = Partner::query()->where('name', 'Gustavo Comprador')->sole();
    $sale = CommercialDocument::query()->findOrFail($delivery->result['records'][1]['internal_id']);

    expect($sale->parties()->where('role', 'customer')->value('partner_id'))->toBe($client->id)
        ->and($sale->items->pluck('product_id')->all())->toBe([$product->id]);
});

test('falha numa ação desfaz as gravações das ações anteriores do mesmo evento', function () {
    $webhook = inboundWebhookFor([
        'target_key' => 'client',
        'mapping' => nameEmailMapping(),
        'routes' => [['name' => 'Venda', 'target_key' => 'sale', 'mapping' => saleFromPreviousAction('principal')]],
    ]);

    $delivery = runInbound($webhook, [
        'id' => 'ord_51',
        'customer' => ['name' => 'Helena Revertida', 'email' => 'helena@x.com'],
        'items' => [['sku' => 'SKU-INEXISTENTE', 'qty' => 1, 'price' => 5]],
    ]);

    expect($delivery->status)->toBe(InboundWebhookDeliveryStatus::Failed)
        ->and($delivery->error_message)->toStartWith('Venda:')
        ->and(Partner::query()->where('name', 'Helena Revertida')->exists())->toBeFalse()
        ->and(InboundWebhookRecordLink::query()->where('external_id', 'ord_51')->exists())->toBeFalse();
});

test('destino principal no modo "senão" só roda quando nenhuma ação condicional atende', function () {
    $webhook = inboundWebhookFor([
        'target_key' => 'client',
        'principal_mode' => 'fallback',
        'mapping' => nameEmailMapping(),
        'routes' => [['name' => 'Fornecedor', 'target_key' => 'supplier', 'mapping' => nameEmailMapping(),
            'conditions' => ['rules' => [['path' => '$.kind', 'operator' => 'equals', 'value' => 'supplier']]]]],
    ]);

    $fallback = runInbound($webhook, ['kind' => 'person', 'id' => 'k1', 'customer' => ['name' => 'Iara Padrão', 'email' => 'iara@x.com']]);
    $matched = runInbound($webhook, ['kind' => 'supplier', 'id' => 'k2', 'customer' => ['name' => 'Jota Fornece', 'email' => 'jota@x.com']]);

    expect(array_column($fallback->actions_run, 'key'))->toBe(['principal'])
        ->and((bool) Partner::query()->where('name', 'Iara Padrão')->sole()->is_client)->toBeTrue()
        ->and(array_column($matched->actions_run, 'key'))->toBe(['fornecedor'])
        ->and((bool) Partner::query()->where('name', 'Jota Fornece')->sole()->is_client)->toBeFalse();
});

test('simulação com várias ações mostra cada uma sem gravar e aceita referência a registro ainda não criado', function () {
    saleProduct('SKU-ACT-2');
    $webhook = inboundWebhookFor([
        'target_key' => 'client',
        'mapping' => nameEmailMapping(),
        'routes' => [['name' => 'Venda', 'target_key' => 'sale', 'mapping' => saleFromPreviousAction('principal')]],
    ]);

    $result = app(InboundWebhookService::class)->test($webhook, [
        'id' => 'ord_52',
        'customer' => ['name' => 'Karina Simulada', 'email' => 'karina@x.com'],
        'items' => [['sku' => 'SKU-ACT-2', 'qty' => 1, 'price' => 7]],
    ]);

    expect($result['status'])->toBe('succeeded', json_encode($result['actions']))
        ->and(array_column($result['actions'], 'status'))->toBe(['succeeded', 'succeeded'])
        ->and(Partner::query()->where('name', 'Karina Simulada')->exists())->toBeFalse()
        ->and(CommercialDocument::query()->where('type', 'sale')->whereHas('items', fn ($query) => $query->where('product_id', Product::query()->where('sku', 'SKU-ACT-2')->value('id')))->exists())->toBeFalse();
});

test('venda sem depósito no de/para usa o depósito padrão da filial principal, como a tela de venda', function () {
    $product = Product::query()->create([
        'sku' => 'SKU-ACT-STOCK',
        'name' => 'Produto com estoque',
        'control_mode' => ControlMode::QuantityTracked,
        'tracks_stock' => true,
        'sale_enabled' => true,
        'status' => 'active',
    ]);
    $webhook = inboundWebhookFor([
        'target_key' => 'client',
        'mapping' => nameEmailMapping(),
        'routes' => [['name' => 'Venda', 'target_key' => 'sale', 'mapping' => saleFromPreviousAction('principal')]],
    ]);

    $delivery = runInbound($webhook, [
        'id' => 'ord_60',
        'customer' => ['name' => 'Lia Estoque', 'email' => 'lia@x.com'],
        'items' => [['sku' => $product->sku, 'qty' => 1, 'price' => 10]],
    ]);

    expect($delivery->status)->toBe(InboundWebhookDeliveryStatus::Succeeded, (string) $delivery->error_message);

    $sale = CommercialDocument::query()->findOrFail($delivery->result['records'][1]['internal_id']);
    expect($sale->warehouse_id)->not->toBeNull()
        ->and(Warehouse::query()->whereKey($sale->warehouse_id)->value('active'))->toBeTrue();
});
