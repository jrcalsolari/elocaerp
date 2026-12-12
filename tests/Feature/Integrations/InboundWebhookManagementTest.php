<?php

declare(strict_types=1);

use App\Models\InboundWebhook;
use App\Models\User;
use App\Support\Authorization\TenantMemberAuthorizer;
use Database\Seeders\DatabaseSeeder;

require_once __DIR__.'/../../Helpers/TenantHelpers.php';

beforeEach(function () {
    $this->seed(DatabaseSeeder::class);
});

function validInboundPayload(array $overrides = []): array
{
    return array_merge([
        'name' => 'Loja Nuvem',
        'source_system' => 'Loja Nuvem',
        'target_key' => 'client',
        'operation_mode' => 'upsert',
        'external_id_path' => '$.id',
        'mapping' => ['fields' => [['target' => 'name', 'source' => '$.customer.name']], 'children' => []],
    ], $overrides);
}

test('criar webhook gera token, guarda o segredo criptografado e o exibe uma única vez', function () {
    actingAsTenantUser();

    $response = $this->post(route('platform.inbound-webhooks.store'), validInboundPayload());

    $response->assertRedirect(route('platform.inbound-webhooks.index'));

    $webhook = InboundWebhook::query()->where('name', 'Loja Nuvem')->sole();
    $flashed = session('inbound_webhook_secret');

    expect($webhook->source_system)->toBe('loja_nuvem')
        ->and(strlen($webhook->token))->toBe(48)
        ->and($flashed['secret'])->toBe($webhook->signing_secret)
        ->and($webhook->getRawOriginal('signing_secret'))->not->toBe($flashed['secret'])
        ->and($webhook->toArray())->not->toHaveKey('signing_secret');
});

test('mapeamento para campo inexistente no destino é recusado', function () {
    actingAsTenantUser();

    $this->post(route('platform.inbound-webhooks.store'), validInboundPayload([
        'mapping' => ['fields' => [['target' => 'campo_que_nao_existe', 'source' => '$.x']], 'children' => []],
    ]))->assertSessionHasErrors(['mapping.fields.0.target' => 'Campo "campo_que_nao_existe" não existe no destino.']);

    expect(InboundWebhook::query()->count())->toBe(0);
});

test('caminho do ID externo inválido é recusado', function () {
    actingAsTenantUser();

    $this->post(route('platform.inbound-webhooks.store'), validInboundPayload(['external_id_path' => '$.items[abc']))
        ->assertSessionHasErrors('external_id_path');
});

test('ações condicionais são salvas com chave derivada do nome e condições normalizadas', function () {
    actingAsTenantUser();
    $this->post(route('platform.inbound-webhooks.store'), validInboundPayload());
    $webhook = InboundWebhook::query()->where('name', 'Loja Nuvem')->sole();

    $this->put(route('platform.inbound-webhooks.update', $webhook), [
        'principal_mode' => 'fallback',
        'routes' => [[
            'name' => 'Pedido pago',
            'target_key' => 'sale',
            'stop_after' => true,
            'conditions' => ['match' => 'any', 'rules' => [['path' => '$.event_name', 'operator' => 'equals', 'value' => 'order.paid']]],
            'mapping' => ['fields' => [['target' => 'partner_id', 'source' => '$actions.principal.id']], 'children' => []],
        ]],
    ])->assertSessionHasNoErrors();

    $route = $webhook->fresh()->routes[0];
    expect($route['key'])->toBe('pedido_pago')
        ->and($route['stop_after'])->toBeTrue()
        ->and($route['conditions']['match'])->toBe('any')
        ->and($webhook->fresh()->principal_mode->value)->toBe('fallback');
});

test('ação condicional com destino ou campo inválido é recusada no índice da ação', function () {
    actingAsTenantUser();
    $this->post(route('platform.inbound-webhooks.store'), validInboundPayload());
    $webhook = InboundWebhook::query()->where('name', 'Loja Nuvem')->sole();

    $this->put(route('platform.inbound-webhooks.update', $webhook), [
        'routes' => [
            ['name' => 'Sem destino', 'target_key' => 'inexistente', 'conditions' => ['rules' => []]],
            ['name' => 'Campo errado', 'target_key' => 'client', 'conditions' => ['rules' => []],
                'mapping' => ['fields' => [['target' => 'nao_existe', 'source' => '$.x']], 'children' => []]],
        ],
    ])->assertSessionHasErrors(['routes.0.target_key', 'routes.1.mapping.fields.0.target']);

    expect($webhook->fresh()->routes)->toBeNull();
});

test('simulação devolve a prévia no flash sem gravar o destino', function () {
    actingAsTenantUser();
    $this->post(route('platform.inbound-webhooks.store'), validInboundPayload());
    $webhook = InboundWebhook::query()->sole();

    $this->post(route('platform.inbound-webhooks.test', $webhook), [
        'payload_json' => json_encode(['id' => 'c1', 'customer' => ['name' => 'Fernanda Teste']]),
    ])->assertSessionHas('inbound_webhook_test', fn (array $result) => $result['status'] === 'succeeded'
        && $result['preview']['data']['name'] === 'Fernanda Teste');
});

test('JSON inválido na simulação mostra erro no campo', function () {
    actingAsTenantUser();
    $this->post(route('platform.inbound-webhooks.store'), validInboundPayload());
    $webhook = InboundWebhook::query()->sole();

    $this->post(route('platform.inbound-webhooks.test', $webhook), ['payload_json' => '{"id": '])
        ->assertSessionHasErrors(['payload' => 'O conteúdo colado não é um JSON válido.']);
});

test('permissão de webhooks de saída não dá acesso aos webhooks de entrada', function () {
    $user = User::query()->where('email', 'operador@gestaohub.test')->firstOrFail();
    actingAsTenantUser($user);
    $user->syncRoles([]);
    TenantMemberAuthorizer::ensureMember($user)->syncPermissions(['platform.webhooks.view', 'platform.webhooks.create']);

    $this->get(route('platform.inbound-webhooks.index'))->assertForbidden();
    $this->post(route('platform.inbound-webhooks.store'), validInboundPayload())->assertForbidden();

    expect(InboundWebhook::query()->count())->toBe(0);
});

test('tela de webhooks de entrada entrega a lista e o catálogo de destinos', function () {
    actingAsTenantUser();
    $this->post(route('platform.inbound-webhooks.store'), validInboundPayload());

    $this->get(route('platform.inbound-webhooks.index'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Platform/InboundWebhooks/Index')
            ->missing('webhooks')
            ->loadDeferredProps('inbound-webhooks', fn ($reload) => $reload
                ->has('webhooks', 1)
                ->where('webhooks.0.name', 'Loja Nuvem')
                ->missing('webhooks.0.signing_secret')
                ->where('catalog.targets', fn ($targets) => collect($targets)->pluck('key')->contains('sale')
                    && collect($targets)->firstWhere('key', 'sale')['children'][0]['key'] === 'items')));
});
