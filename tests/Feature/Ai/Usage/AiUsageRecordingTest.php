<?php

use App\Ai\Agents\ScreenCopilotAgent;
use App\Ai\Support\AiAssistantContext;
use App\Ai\Usage\AiUsageContext;
use App\Ai\Usage\AiUsageRecorder;
use App\Enums\AiUsageOperation;
use App\Enums\AiUsageSource;
use App\Models\AiUsageEvent;
use App\Models\ExchangeRate;
use App\Services\Ai\AiChatService;
use Database\Seeders\DatabaseSeeder;
use Laravel\Ai\Responses\Data\Meta;
use Laravel\Ai\Responses\Data\Usage;
use Laravel\Ai\Responses\TextResponse;

beforeEach(function () {
    $this->seed(DatabaseSeeder::class);
    actingAsTenantUser();
    config(['ai_assistant.streaming' => false, 'ai_assistant.models.screen' => 'gpt-5.4-mini']);
    ExchangeRate::query()->where('currency_pair', ExchangeRate::USD_BRL)->delete();
    ExchangeRate::query()->create(['currency_pair' => ExchangeRate::USD_BRL, 'rate' => '5.000000', 'rate_date' => now()->toDateString(), 'source' => 'bcb_ptax']);
});

function sendCopilotMessage(string $message, Usage $usage, string $route = 'settings.cost-centers.index'): AiUsageEvent
{
    ScreenCopilotAgent::fake([new TextResponse('Existem 3 centros de custo.', $usage, new Meta('openai', 'gpt-5.4-mini-2026-03-17'))]);

    $context = AiAssistantContext::fromArray(['route' => $route]);
    $chat = app(AiChatService::class);
    $conversation = $chat->findOrCreateConversation(auth()->user(), $context);
    $chat->processMessage($conversation, auth()->user(), $message, $context);

    return AiUsageEvent::query()->where('conversation_id', $conversation->id)->sole();
}

test('turno do copiloto grava origem, tokens e custo exato pela tabela de preços e PTAX', function () {
    $event = sendCopilotMessage('Quantos centros de custo existem?', new Usage(1000, 200, 0, 500, 50));

    // gpt-5.4-mini: entrada 0,75 · cache 0,075 · saída 4,50 por 1M → 750 + 37,5 + 900 = 1687,5 / 1M
    expect($event->source)->toBe(AiUsageSource::ScreenCopilot)
        ->and($event->route_name)->toBe('settings.cost-centers.index')
        ->and($event->screen_key)->not->toBeEmpty()
        ->and($event->tenant_id)->toBe('demo')
        ->and($event->user_id)->toBe(auth()->id())
        ->and($event->model)->toBe('gpt-5.4-mini-2026-03-17')
        ->and($event->requested_model)->toBe('gpt-5.4-mini')
        ->and($event->input_tokens)->toBe(1000)
        ->and($event->cached_input_tokens)->toBe(500)
        ->and($event->output_tokens)->toBe(200)
        ->and($event->reasoning_tokens)->toBe(50)
        ->and($event->total_tokens)->toBe(1700)
        ->and((string) $event->cost_usd)->toBe('0.00168750')
        ->and((string) $event->usd_brl_rate)->toBe('5.000000')
        ->and((string) $event->cost_brl)->toBe('0.008438')
        ->and($event->pricing_missing)->toBeFalse()
        ->and($event->rate_fallback)->toBeFalse();
});

test('textos de entrada e saída ficam guardados no payload separado', function () {
    $event = sendCopilotMessage('Quantos centros de custo existem?', new Usage(10, 5));

    expect($event->payload->input_text)->toBe('Quantos centros de custo existem?')
        ->and($event->payload->output_text)->toBe('Existem 3 centros de custo.')
        ->and($event->payload->instructions)->not->toBeEmpty();
});

test('segredos são mascarados antes de gravar os textos', function () {
    $event = sendCopilotMessage('Minha chave é sk-abcdefghijklmnopqrstuvwxyz123456', new Usage(10, 5));

    expect($event->payload->input_text)->toBe('Minha chave é [REDACTED]');
});

test('contexto longo usa a faixa de preço do passo que passou de 272 mil tokens', function () {
    config(['ai_assistant.models.screen' => 'gpt-5.5']);
    ScreenCopilotAgent::fake([new TextResponse('ok', new Usage(300_000, 1_000), new Meta('openai', 'gpt-5.5'))]);

    $context = AiAssistantContext::fromArray(['route' => 'settings.cost-centers.index']);
    $chat = app(AiChatService::class);
    $conversation = $chat->findOrCreateConversation(auth()->user(), $context);
    $chat->processMessage($conversation, auth()->user(), 'Resuma', $context);

    // faixa longa do gpt-5.5: entrada 10,00 · saída 45,00 → 3,00 + 0,045
    expect((string) AiUsageEvent::query()->where('conversation_id', $conversation->id)->value('cost_usd'))->toBe('3.04500000');
});

test('modelo sem preço grava os tokens com custo nulo e marca a falta de preço', function () {
    config(['ai_assistant.models.screen' => 'modelo-desconhecido']);
    ScreenCopilotAgent::fake([new TextResponse('ok', new Usage(100, 10), new Meta('openai', 'modelo-desconhecido'))]);

    $context = AiAssistantContext::fromArray(['route' => 'settings.cost-centers.index']);
    $chat = app(AiChatService::class);
    $conversation = $chat->findOrCreateConversation(auth()->user(), $context);
    $chat->processMessage($conversation, auth()->user(), 'Oi', $context);

    $event = AiUsageEvent::query()->where('conversation_id', $conversation->id)->sole();

    expect($event->cost_usd)->toBeNull()
        ->and($event->cost_brl)->toBeNull()
        ->and($event->pricing_missing)->toBeTrue()
        ->and($event->total_tokens)->toBe(110);
});

test('sem PTAX sincronizada usa a cotação de reserva e marca o registro', function () {
    ExchangeRate::query()->delete();
    config(['ai_usage.fallback_usd_brl' => '6.00']);

    $event = sendCopilotMessage('Oi', new Usage(1_000_000, 0));

    expect((string) $event->cost_usd)->toBe('0.75000000')
        ->and((string) $event->cost_brl)->toBe('4.500000')
        ->and($event->rate_fallback)->toBeTrue();
});

test('rodada de avaliação interna continua marcada como avaliação ao passar pelas telas', function () {
    AiUsageContext::remember(['source' => AiUsageSource::Eval]);

    $event = sendCopilotMessage('Oi', new Usage(10, 5));

    expect($event->source)->toBe(AiUsageSource::Eval)
        ->and($event->route_name)->toBe('settings.cost-centers.index');
});

test('voz da ElevenLabs é cobrada por caractere', function () {
    $event = AiUsageContext::scope(['source' => AiUsageSource::TextToSpeech], fn () => app(AiUsageRecorder::class)->record([
        'operation' => AiUsageOperation::TextToSpeech,
        'provider' => 'eleven',
        'model' => 'eleven_flash_v2_5',
        'units' => 1234,
        'unit_type' => 'characters',
    ]));

    // US$ 0,05 por 1.000 caracteres
    expect((string) $event->cost_usd)->toBe('0.06170000')
        ->and($event->source)->toBe(AiUsageSource::TextToSpeech);
});
