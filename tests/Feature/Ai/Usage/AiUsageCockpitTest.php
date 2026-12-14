<?php

use App\Models\AiUsageEvent;
use App\Models\User;
use App\Services\Cockpit\CockpitTabRegistry;
use App\Support\Authorization\SystemRoles;
use App\Support\Authorization\TenantMemberAuthorizer;
use Database\Seeders\DatabaseSeeder;

beforeEach(function () {
    $this->seed(DatabaseSeeder::class);
});

function aiTabWidget(string $key): mixed
{
    return collect(app(CockpitTabRegistry::class)->metrics('ia')['widgets'])->firstWhere('key', $key)['value'] ?? null;
}

test('aba de IA do Cockpit soma só o consumo da própria empresa', function () {
    actingAsTenantUser();
    $before = aiTabWidget('ai_tokens_month');

    AiUsageEvent::factory()->forTenant('outra-empresa')->create(['total_tokens' => 50_000]);
    expect(aiTabWidget('ai_tokens_month'))->toBe($before);

    AiUsageEvent::factory()->forTenant('demo')->create(['total_tokens' => 700]);
    expect(aiTabWidget('ai_tokens_month'))->toBe($before + 700);
});

test('aba de IA do Cockpit fica oculta para quem não tem a permissão de consumo', function () {
    $operator = User::factory()->create(['is_master' => false]);
    actingAsTenantUser($operator);
    $operator->syncRoles([SystemRoles::OPERATOR]);

    expect(app(CockpitTabRegistry::class)->isTabAccessible('ia'))->toBeFalse();

    TenantMemberAuthorizer::ensureMember($operator)->givePermissionTo('cockpit.ai_usage');

    expect(app(CockpitTabRegistry::class)->isTabAccessible('ia'))->toBeTrue();
});
