<?php

use App\Models\AiModelPricing;
use App\Models\AiUsageEvent;
use App\Models\AiUsagePayload;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->seed(DatabaseSeeder::class);
    $this->master = User::query()->where('email', 'admin@gestaohub.test')->firstOrFail();
});

test('usuário que não é master não acessa o painel nem os textos de uso de IA', function () {
    $user = User::factory()->create(['is_master' => false]);
    $event = AiUsageEvent::factory()->create();

    $this->actingAs($user)->get(route('platform.ai-usage.index'))->assertForbidden();
    $this->actingAs($user)->post(route('platform.ai-usage.detail'), ['event' => $event->id])->assertForbidden();
});

test('master vê os totais exatos filtrados por empresa', function () {
    AiUsageEvent::factory()->forTenant('empresa-a')->create(['total_tokens' => 1000, 'cost_usd' => '0.00100001', 'cost_brl' => '0.005000']);
    AiUsageEvent::factory()->forTenant('empresa-a')->create(['total_tokens' => 500, 'cost_usd' => '0.00200002', 'cost_brl' => '0.010000']);
    AiUsageEvent::factory()->forTenant('empresa-b')->create(['total_tokens' => 9999, 'cost_usd' => '9.00000000']);

    $this->actingAs($this->master)
        ->get(route('platform.ai-usage.index', ['tenant_id' => 'empresa-a']))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Platform/AiUsage/Index')
            ->where('dashboard.totals.total_tokens', 1500)
            ->where('dashboard.totals.calls', 2)
            ->where('dashboard.totals.cost_usd', '0.00300003')
            ->where('dashboard.totals.cost_brl', '0.015000')
            ->has('events.data', 2)
            ->missing('selectedEvent'));
});

test('master abre a chamada e vê os textos de entrada e saída', function () {
    $event = AiUsageEvent::factory()->forTenant('empresa-a')->create();
    AiUsagePayload::query()->create([
        'usage_event_id' => $event->id,
        'input_text' => 'Quanto faturei?',
        'output_text' => 'R$ 10.000,00',
    ]);

    $this->actingAs($this->master)
        ->post(route('platform.ai-usage.detail'), ['event' => $event->id], [
            'X-Inertia' => 'true',
            'X-Inertia-Partial-Component' => 'Platform/AiUsage/Index',
            'X-Inertia-Partial-Data' => 'selectedEvent',
        ])
        ->assertOk()
        ->assertJsonPath('props.selectedEvent.payload.input_text', 'Quanto faturei?')
        ->assertJsonPath('props.selectedEvent.payload.output_text', 'R$ 10.000,00');
});

test('preço novo encerra a vigência do anterior do mesmo modelo', function () {
    $previous = AiModelPricing::factory()->create(['provider' => 'openai', 'model' => 'modelo-x', 'effective_from' => '2026-01-01']);

    $this->actingAs($this->master)
        ->post(route('platform.ai-usage.pricings.store'), [
            'provider' => 'openai',
            'model' => 'modelo-x',
            'operation' => 'text',
            'input_per_mtok_usd' => '1.25',
            'output_per_mtok_usd' => '10',
            'effective_from' => '2026-12-01',
        ])
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    expect($previous->fresh()->effective_to->toDateString())->toBe('2026-11-30')
        ->and(AiModelPricing::query()->where('model', 'modelo-x')->whereNull('effective_to')->value('input_per_mtok_usd'))->toBe('1.250000');
});

test('cadastro de preço exige modelo e tarifas', function () {
    $this->actingAs($this->master)
        ->post(route('platform.ai-usage.pricings.store'), ['provider' => 'openai', 'operation' => 'text'])
        ->assertSessionHasErrors(['model', 'input_per_mtok_usd', 'output_per_mtok_usd', 'effective_from']);
});
