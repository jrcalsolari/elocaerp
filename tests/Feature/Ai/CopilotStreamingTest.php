<?php

use App\Ai\Capabilities\CapabilityAugmentedAgent;
use App\Ai\Runtime\AiTextStreamBroadcaster;
use App\Events\Realtime\AiMessageDelta;
use App\Models\AiConversation;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Support\Facades\Event;

require_once __DIR__.'/../../Helpers/TenantHelpers.php';

beforeEach(function () {
    $this->seed(DatabaseSeeder::class);
    actingAsTenantUser();
});

const STREAMED_ANSWER = 'Analisei os períodos de locação e não encontrei nada fora do normal hoje.';

function runStreamedCapability(): AiConversation
{
    CapabilityAugmentedAgent::fake([STREAMED_ANSWER]);

    $response = test()->postJson(route('ai.chat.capabilities.run', 'blind_spot_analysis'), [
        'context' => ['route' => 'commercial.rentals.index'],
        'input' => [],
    ])->assertOk();

    return AiConversation::query()->findOrFail($response->json('conversation.id'));
}

test('resposta do copiloto é transmitida em trechos no canal da conversa e a mensagem final continua igual', function () {
    Event::fake([AiMessageDelta::class]);

    $conversation = runStreamedCapability();
    $deltas = Event::dispatched(AiMessageDelta::class)->map(fn (array $call) => $call[0]);

    expect($deltas)->not->toBeEmpty()
        ->and($deltas->first()->reset)->toBeTrue()
        ->and($deltas->pluck('streamId')->unique())->toHaveCount(1)
        ->and($deltas->map(fn (AiMessageDelta $event) => $event->delta)->implode(''))->toContain(STREAMED_ANSWER)
        ->and($deltas->first()->broadcastOn()[0]->name)->toBe('private-tenant.'.tenant('id').'.ai.'.$conversation->uuid)
        ->and($conversation->messages()->where('role', 'assistant')->latest()->value('content'))->toContain(STREAMED_ANSWER);
});

test('streaming desligado na configuração não transmite trechos', function () {
    config(['ai_assistant.streaming' => false]);
    Event::fake([AiMessageDelta::class]);

    runStreamedCapability();

    Event::assertNotDispatched(AiMessageDelta::class);
});

test('novo passo do modelo descarta o anúncio já transmitido e recomeça o rascunho', function () {
    Event::fake([AiMessageDelta::class]);
    $stream = new AiTextStreamBroadcaster((string) tenant('id'), 'conversa', minChars: 5, maxDelaySeconds: 60);

    $stream->push('Vou consultar');
    $stream->restart();
    $stream->push('Pronto');
    $stream->push('!');
    $stream->flush();

    $resets = Event::dispatched(AiMessageDelta::class)->map(fn (array $call) => [$call[0]->delta, $call[0]->reset])->all();

    expect($resets)->toBe([['Vou consultar', true], ['Pronto', true], ['!', false]]);
});
