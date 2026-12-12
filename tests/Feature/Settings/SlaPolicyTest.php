<?php

use App\Models\SlaPolicy;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Support\Facades\DB;

require_once __DIR__.'/../../Helpers/TenantHelpers.php';

beforeEach(function () {
    $this->seed(DatabaseSeeder::class);
});

test('usuário autenticado pode listar políticas de SLA', function () {
    actingAsTenantUser();

    $this->get(route('settings.sla-policies.index'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Settings/SlaPolicies/Index')
            ->has('policies.data')
            ->has('tqlSchema')
            ->has('priorities')
            ->has('defaultTargets')
        );
});

test('usuário autenticado pode cadastrar política de SLA', function () {
    actingAsTenantUser();

    $targets = SlaPolicy::defaultTargets();

    $this->post(route('settings.sla-policies.store'), [
        'name' => 'Plantão',
        'is_default' => false,
        'pause_on_waiting' => true,
        'use_business_hours' => true,
        'targets' => $targets,
    ])->assertRedirect();

    withTenant(function () {
        $policy = SlaPolicy::query()->where('name', 'Plantão')->first();

        expect($policy)->not->toBeNull()
            ->and($policy->targets['critical']['first_response_minutes'])->toBe(60)
            ->and($policy->is_default)->toBeFalse();
    });
});

test('usuário autenticado pode atualizar política de SLA', function () {
    actingAsTenantUser();

    $policy = withTenant(fn () => SlaPolicy::query()->create([
        'name' => 'Expressa',
        'is_default' => false,
        'pause_on_waiting' => false,
        'use_business_hours' => false,
        'targets' => SlaPolicy::defaultTargets(),
    ]));

    $targets = SlaPolicy::defaultTargets();
    $targets['medium']['first_response_minutes'] = 120;

    $this->put(route('settings.sla-policies.update', $policy), [
        'name' => 'Expressa revisada',
        'is_default' => false,
        'pause_on_waiting' => true,
        'use_business_hours' => true,
        'targets' => $targets,
    ])->assertRedirect();

    withTenant(function () use ($policy) {
        $fresh = $policy->fresh();

        expect($fresh->name)->toBe('Expressa revisada')
            ->and($fresh->pause_on_waiting)->toBeTrue()
            ->and($fresh->targets['medium']['first_response_minutes'])->toBe(120);
    });
});

test('lista de políticas normaliza metas no formato P1 a P4 do modal', function () {
    actingAsTenantUser();

    $policy = withTenant(function () {
        $policy = SlaPolicy::query()->create([
            'name' => 'Obra urgente QA',
            'is_default' => false,
            'pause_on_waiting' => true,
            'use_business_hours' => true,
            'targets' => SlaPolicy::defaultTargets(),
        ]);

        DB::table('sla_policies')->where('id', $policy->id)->update([
            'targets' => json_encode([
                ['priority' => 'high', 'first_response_minutes' => 30, 'resolution_minutes' => 240],
                ['priority' => 'medium', 'first_response_minutes' => 60, 'resolution_minutes' => 480],
                ['priority' => 'low', 'first_response_minutes' => 120, 'resolution_minutes' => 960],
            ]),
        ]);

        return $policy->fresh();
    });

    expect($policy->targets)->toHaveKeys(['critical', 'high', 'medium', 'low'])
        ->and($policy->targets['critical']['first_response_minutes'])->toBe(60)
        ->and($policy->targets['high']['first_response_minutes'])->toBe(30)
        ->and($policy->targets['medium']['resolution_minutes'])->toBe(480)
        ->and($policy->targets['low']['resolution_minutes'])->toBe(960);

    $this->get(route('settings.sla-policies.index'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Settings/SlaPolicies/Index')
            ->has('priorities', 4)
            ->where('priorities.0.value', 'critical')
            ->where('priorities.1.value', 'high')
            ->where('priorities.2.value', 'medium')
            ->where('priorities.3.value', 'low')
            ->where('policies.data', function ($rows) use ($policy) {
                $row = collect($rows)->firstWhere('id', $policy->id);

                return $row
                    && array_keys($row['targets'] ?? []) === ['critical', 'high', 'medium', 'low']
                    && (int) $row['targets']['high']['first_response_minutes'] === 30
                    && (int) $row['targets']['medium']['resolution_minutes'] === 480;
            })
        );
});

test('política padrão não pode ser excluída', function () {
    actingAsTenantUser();

    $policy = withTenant(fn () => SlaPolicy::query()->where('is_default', true)->first());

    $this->delete(route('settings.sla-policies.destroy', $policy))
        ->assertRedirect()
        ->assertSessionHasErrors('delete');

    withTenant(fn () => expect(SlaPolicy::query()->find($policy->id))->not->toBeNull());
});
