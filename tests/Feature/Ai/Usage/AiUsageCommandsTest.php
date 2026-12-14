<?php

use App\Models\AiUsageEvent;
use App\Models\AiUsagePayload;
use App\Models\ExchangeRate;
use Illuminate\Support\Facades\Http;

test('expurgo apaga os textos antigos e mantém tokens e custos', function () {
    $old = AiUsageEvent::factory()->create(['cost_usd' => '0.50000000']);
    $oldPayload = AiUsagePayload::query()->create(['usage_event_id' => $old->id, 'input_text' => 'antigo', 'output_text' => 'resposta']);
    $oldPayload->forceFill(['created_at' => now()->subDays(181)])->save();
    $recent = AiUsageEvent::factory()->create();
    $recentPayload = AiUsagePayload::query()->create(['usage_event_id' => $recent->id, 'input_text' => 'recente']);

    $this->artisan('ai-usage:purge-payloads')->assertSuccessful();

    expect($oldPayload->fresh()->input_text)->toBeNull()
        ->and($oldPayload->fresh()->purged_at)->not->toBeNull()
        ->and((string) $old->fresh()->cost_usd)->toBe('0.50000000')
        ->and($recentPayload->fresh()->input_text)->toBe('recente');
});

test('sincronização grava a PTAX de fechamento de cada dia', function () {
    Http::preventStrayRequests();
    Http::fake([
        'olinda.bcb.gov.br/*' => Http::response(['value' => [
            ['cotacaoVenda' => 5.7001, 'dataHoraCotacao' => '2026-12-10 10:00:00.000'],
            ['cotacaoVenda' => 5.7344, 'dataHoraCotacao' => '2026-12-10 13:05:00.000'],
            ['cotacaoVenda' => 5.7407, 'dataHoraCotacao' => '2026-12-11 13:04:00.000'],
        ]]),
    ]);

    $this->artisan('exchange-rates:sync')->assertSuccessful();

    expect(ExchangeRate::query()->whereDate('rate_date', '2026-12-10')->value('rate'))->toBe('5.734400')
        ->and(ExchangeRate::query()->whereDate('rate_date', '2026-12-11')->value('rate'))->toBe('5.740700');
});
