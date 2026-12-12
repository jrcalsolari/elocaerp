<?php

declare(strict_types=1);

use App\Enums\InboundWebhookDeliveryStatus;
use App\Enums\InboundWebhookStatus;
use App\Jobs\Integrations\ProcessInboundWebhookDeliveryJob;
use App\Models\InboundWebhook;
use App\Models\InboundWebhookDelivery;
use App\Services\Integrations\Inbound\InboundWebhookService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Support\Facades\Queue;
use Illuminate\Testing\TestResponse;

require_once __DIR__.'/../../Helpers/TenantHelpers.php';

beforeEach(function () {
    $this->seed(DatabaseSeeder::class);
    actingAsTenantUser();
    Queue::fake();
});

/**
 * @param  array<string, mixed>  $attributes
 * @return array{webhook: InboundWebhook, secret: string}
 */
function makeInboundWebhook(array $attributes = []): array
{
    return app(InboundWebhookService::class)->create(array_merge([
        'name' => 'Loja virtual',
        'source_system' => 'loja',
        'target_key' => 'client',
        'operation_mode' => 'upsert',
        'external_id_path' => '$.id',
        'event_id_path' => '$.event_id',
        'mapping' => ['fields' => [['target' => 'name', 'source' => '$.name']], 'children' => []],
    ], $attributes), null);
}

/**
 * @param  array<string, mixed>  $payload
 */
function sendSignedInbound(InboundWebhook $webhook, string $secret, array $payload, array $headers = []): TestResponse
{
    $signature = hash_hmac('sha256', json_encode($payload), $secret);

    return test()->withHeaders(array_merge(['X-Signature' => $signature], $headers))
        ->postJson(route('api.inbound-webhooks.receive', ['token' => $webhook->token]), $payload);
}

test('evento com assinatura válida é aceito, registrado e enfileirado', function () {
    ['webhook' => $webhook, 'secret' => $secret] = makeInboundWebhook();

    $response = sendSignedInbound($webhook, $secret, ['event_id' => 'evt-1', 'id' => 'c-1', 'name' => 'Ana']);

    $response->assertStatus(202)->assertJsonStructure(['delivery_id']);

    $delivery = InboundWebhookDelivery::query()->findOrFail($response->json('delivery_id'));
    expect($delivery->status)->toBe(InboundWebhookDeliveryStatus::Received)
        ->and($delivery->external_id)->toBe('c-1')
        ->and($delivery->payload)->toBe(['event_id' => 'evt-1', 'id' => 'c-1', 'name' => 'Ana']);

    Queue::assertPushed(ProcessInboundWebhookDeliveryJob::class, fn ($job) => $job->deliveryId === $delivery->id);
});

test('assinatura inválida é recusada com 401 e registrada sem o corpo', function () {
    ['webhook' => $webhook] = makeInboundWebhook();

    sendSignedInbound($webhook, 'segredo-errado', ['event_id' => 'evt-1', 'name' => 'Ana'])->assertStatus(401);

    $delivery = InboundWebhookDelivery::query()->where('inbound_webhook_id', $webhook->id)->sole();
    expect($delivery->status)->toBe(InboundWebhookDeliveryStatus::Rejected)
        ->and($delivery->payload)->toBeNull()
        ->and($delivery->headers['x-signature'])->toBe('[oculto]');

    Queue::assertNothingPushed();
});

test('token desconhecido responde 404', function () {
    $this->postJson(route('api.inbound-webhooks.receive', ['token' => str_repeat('a', 48)]), ['x' => 1])
        ->assertNotFound();
});

test('webhook pausado responde 423 sem enfileirar', function () {
    ['webhook' => $webhook, 'secret' => $secret] = makeInboundWebhook(['status' => InboundWebhookStatus::Paused->value]);

    sendSignedInbound($webhook, $secret, ['event_id' => 'evt-1'])->assertStatus(423);

    Queue::assertNothingPushed();
});

test('evento repetido com o mesmo ID responde 200 sem duplicar', function () {
    ['webhook' => $webhook, 'secret' => $secret] = makeInboundWebhook();
    $payload = ['event_id' => 'evt-dup', 'id' => 'c-1', 'name' => 'Ana'];

    $first = sendSignedInbound($webhook, $secret, $payload)->assertStatus(202);
    sendSignedInbound($webhook, $secret, $payload)
        ->assertOk()
        ->assertJson(['duplicate' => true, 'delivery_id' => $first->json('delivery_id')]);

    expect(InboundWebhookDelivery::query()->where('inbound_webhook_id', $webhook->id)->count())->toBe(1);
    Queue::assertPushed(ProcessInboundWebhookDeliveryJob::class, 1);
});

test('timestamp fora da tolerância é recusado mesmo com assinatura correta', function () {
    ['webhook' => $webhook, 'secret' => $secret] = makeInboundWebhook([
        'timestamp_header' => 'X-Timestamp',
        'timestamp_tolerance_seconds' => 300,
    ]);
    $payload = ['event_id' => 'evt-old'];
    $timestamp = (string) now()->subHour()->getTimestamp();
    $signature = hash_hmac('sha256', $timestamp.'.'.json_encode($payload), $secret);

    $this->withHeaders(['X-Signature' => $signature, 'X-Timestamp' => $timestamp])
        ->postJson(route('api.inbound-webhooks.receive', ['token' => $webhook->token]), $payload)
        ->assertStatus(401);

    $fresh = (string) now()->getTimestamp();
    $this->withHeaders(['X-Signature' => hash_hmac('sha256', $fresh.'.'.json_encode($payload), $secret), 'X-Timestamp' => $fresh])
        ->postJson(route('api.inbound-webhooks.receive', ['token' => $webhook->token]), $payload)
        ->assertStatus(202);
});

test('segredo anterior continua aceito durante a carência após rotação', function () {
    ['webhook' => $webhook, 'secret' => $oldSecret] = makeInboundWebhook();
    $newSecret = app(InboundWebhookService::class)->rotateSecret($webhook);

    sendSignedInbound($webhook->fresh(), $oldSecret, ['event_id' => 'evt-a'])->assertStatus(202);
    sendSignedInbound($webhook->fresh(), $newSecret, ['event_id' => 'evt-b'])->assertStatus(202);

    $this->travel(2)->days();

    sendSignedInbound($webhook->fresh(), $oldSecret, ['event_id' => 'evt-c'])->assertStatus(401);
});

test('IP fora da lista autorizada é recusado', function () {
    ['webhook' => $webhook, 'secret' => $secret] = makeInboundWebhook(['ip_allowlist' => ['203.0.113.0/24']]);

    sendSignedInbound($webhook, $secret, ['event_id' => 'evt-ip'])->assertForbidden();
});

test('em modo captura o evento vira amostra e não é processado', function () {
    ['webhook' => $webhook, 'secret' => $secret] = makeInboundWebhook();
    app(InboundWebhookService::class)->startListening($webhook);

    sendSignedInbound($webhook->fresh(), $secret, ['event_id' => 'evt-s', 'customer' => ['name' => 'Ana']])->assertStatus(202);

    expect($webhook->fresh()->sample_payload)->toBe(['event_id' => 'evt-s', 'customer' => ['name' => 'Ana']])
        ->and($webhook->fresh()->isListening())->toBeFalse()
        ->and(InboundWebhookDelivery::query()->where('inbound_webhook_id', $webhook->id)->sole()->status)
        ->toBe(InboundWebhookDeliveryStatus::Captured);

    Queue::assertNothingPushed();
});
